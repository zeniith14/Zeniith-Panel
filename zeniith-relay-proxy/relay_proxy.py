"""Proxy relay Zeniith: store-and-forward di pacchetti cifrati.

Riceve dall'agente Windows (nella rete del cliente) i pacchetti cifrati
generati da ADMonitorPro, li tiene in coda in un database sqlite locale, e
li rende disponibili al gestionale Laravel (altrove, mai esposto
pubblicamente) finché non li scarica e conferma la ricezione.

Questo processo non legge MAI il contenuto dei pacchetti: "envelope" è un
blob cifrato end-to-end, la chiave privata per decifrarlo sta solo sul
gestionale. Nessuna dipendenza esterna: solo libreria standard di Python,
cosi' non serve nessun "pip install" sulla VM del cliente.

Avvio:
    RELAY_CONTROL_TOKEN=... python3 relay_proxy.py
"""

from __future__ import annotations

import hashlib
import hmac
import json
import os
import re
import sqlite3
import urllib.error
import urllib.request
from datetime import datetime, timezone
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from typing import Any

DB_PATH = Path(os.environ.get("RELAY_DB_PATH", Path(__file__).resolve().parent / "data" / "relay.sqlite3"))
CONTROL_TOKEN = os.environ.get("RELAY_CONTROL_TOKEN", "")
LISTEN_HOST = os.environ.get("RELAY_LISTEN_HOST", "0.0.0.0")
LISTEN_PORT = int(os.environ.get("RELAY_LISTEN_PORT", "8080"))
MAX_BODY_BYTES = 20 * 1024 * 1024  # 20MB, come il limite lato gestionale.

# Solo per inoltrare l'auto-registrazione (vedi handle_agent_enroll):
# il proxy non conosce i clienti in modo autoritativo, gira la richiesta
# al gestionale vero (via Tailscale) invece di decidere da solo.
# RELAY_GESTIONALE_URL e' l'IP Tailscale (non un nome DNS locale come
# "zeniith.panel.local" - non risolverebbe dalla rete del cliente).
# RELAY_GESTIONALE_HOST, se impostato, forza l'header Host sulla
# richiesta inoltrata: il server web del gestionale fa virtual host per
# nome (nginx/openresty, confermato in produzione con
# `curl -H "Host: zeniith.panel.local" http://<ip-tailscale>/up` -> 200,
# X-Served-By: zeniith.panel.local), quindi un IP nudo senza questo header
# rischia di finire sul vhost sbagliato o su un 404.
GESTIONALE_URL = os.environ.get("RELAY_GESTIONALE_URL", "").rstrip("/")
GESTIONALE_HOST = os.environ.get("RELAY_GESTIONALE_HOST", "")

UUID_RE = re.compile(r"^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$", re.IGNORECASE)
SHA256_RE = re.compile(r"^[0-9a-f]{64}$", re.IGNORECASE)


def now_iso() -> str:
    return datetime.now(timezone.utc).isoformat()


def get_db() -> sqlite3.Connection:
    DB_PATH.parent.mkdir(parents=True, exist_ok=True)
    conn = sqlite3.connect(DB_PATH)
    conn.row_factory = sqlite3.Row
    conn.execute("PRAGMA journal_mode=WAL")
    conn.execute("PRAGMA foreign_keys=ON")
    return conn


def create_schema(conn: sqlite3.Connection) -> None:
    with conn:
        conn.execute(
            """
            CREATE TABLE IF NOT EXISTS relay_machines (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                machine_id TEXT UNIQUE NOT NULL,
                external_customer_id INTEGER NOT NULL,
                customer_name TEXT NOT NULL,
                api_token_hash TEXT UNIQUE NOT NULL,
                active INTEGER NOT NULL DEFAULT 0,
                license_expires_at TEXT,
                encryption_public_key TEXT,
                run_full_check INTEGER NOT NULL DEFAULT 0,
                full_check_period_from TEXT,
                full_check_period_to TEXT,
                security_scan_interval_hours INTEGER,
                last_seen_at TEXT,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )
            """
        )
        conn.execute(
            """
            CREATE TABLE IF NOT EXISTS relay_reports (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                uuid TEXT UNIQUE NOT NULL,
                relay_machine_id INTEGER NOT NULL REFERENCES relay_machines(id) ON DELETE CASCADE,
                content_sha256 TEXT NOT NULL,
                envelope TEXT NOT NULL,
                received_ip TEXT,
                generated_at TEXT NOT NULL,
                delivered_at TEXT,
                created_at TEXT NOT NULL
            )
            """
        )
        conn.execute(
            "CREATE INDEX IF NOT EXISTS idx_relay_reports_pending ON relay_reports (delivered_at, created_at)"
        )
        # "CREATE TABLE IF NOT EXISTS" sopra non tocca una tabella già
        # esistente su un proxy già installato (nessuna colonna nuova
        # comparirebbe lì) - ALTER TABLE va fatto a parte, e sqlite non ha
        # un "ADD COLUMN IF NOT EXISTS": il modo giusto è provare e ignorare
        # l'errore se la colonna c'è già (proxy aggiornato più di una volta).
        try:
            conn.execute("ALTER TABLE relay_machines ADD COLUMN run_full_check INTEGER NOT NULL DEFAULT 0")
        except sqlite3.OperationalError:
            pass
        # Stesso motivo delle colonne sopra: proxy già installati non le
        # hanno finché non arrivano da qui - il periodo scelto con "manda
        # ora i dati" dal gestionale (Machine::requestFullCheck($from, $to))
        # altrimenti non arriverebbe mai alle macchine in modalità relay.
        try:
            conn.execute("ALTER TABLE relay_machines ADD COLUMN full_check_period_from TEXT")
        except sqlite3.OperationalError:
            pass
        try:
            conn.execute("ALTER TABLE relay_machines ADD COLUMN full_check_period_to TEXT")
        except sqlite3.OperationalError:
            pass
        try:
            conn.execute("ALTER TABLE relay_machines ADD COLUMN security_scan_interval_hours INTEGER")
        except sqlite3.OperationalError:
            pass


def init_db() -> None:
    conn = get_db()
    try:
        create_schema(conn)
    finally:
        conn.close()


class ApiError(Exception):
    def __init__(self, status: int, message: str) -> None:
        super().__init__(message)
        self.status = status
        self.message = message


def require_machine(conn: sqlite3.Connection, auth_header: str | None) -> sqlite3.Row:
    token = bearer_token(auth_header)
    if not token:
        raise ApiError(401, "Unauthorized.")

    token_hash = hashlib.sha256(token.encode()).hexdigest()
    machine = conn.execute(
        "SELECT * FROM relay_machines WHERE api_token_hash = ?", (token_hash,)
    ).fetchone()

    if machine is None or not is_machine_usable(machine):
        raise ApiError(401, "Unauthorized.")

    return machine


def require_control_token(auth_header: str | None) -> None:
    token = bearer_token(auth_header) or ""
    if not CONTROL_TOKEN or not hmac.compare_digest(CONTROL_TOKEN, token):
        raise ApiError(401, "Unauthorized.")


def is_machine_usable(machine: sqlite3.Row) -> bool:
    if not machine["active"]:
        return False
    expires_at = machine["license_expires_at"]
    if not expires_at:
        return True
    return datetime.fromisoformat(expires_at) >= datetime.now(timezone.utc)


def bearer_token(auth_header: str | None) -> str | None:
    if not auth_header or not auth_header.startswith("Bearer "):
        return None
    return auth_header[len("Bearer "):].strip() or None


def handle_agent_license_check(conn: sqlite3.Connection, auth_header: str | None, body: dict[str, Any]) -> dict[str, Any]:
    machine = require_machine(conn, auth_header)

    conn.execute(
        "UPDATE relay_machines SET last_seen_at = ?, updated_at = ? WHERE id = ?",
        (now_iso(), now_iso(), machine["id"]),
    )
    conn.commit()

    return {
        "active": True,
        "status": "licensed",
        "customer_id": machine["external_customer_id"],
        "customer_name": machine["customer_name"],
        "machine_id": machine["machine_id"],
        "encryption_public_key": machine["encryption_public_key"],
        "run_full_check": bool(machine["run_full_check"]),
        "full_check_period_from": machine["full_check_period_from"],
        "full_check_period_to": machine["full_check_period_to"],
        "security_scan_interval_hours": machine["security_scan_interval_hours"],
    }


def handle_agent_enroll(auth_header: str | None, body: dict[str, Any]) -> tuple[dict[str, Any], int]:
    """Un PC nuovo, mai visto prima (nessuna riga in relay_machines finché
    non arriva - vedi handle_control_sync_machines), chiede di
    auto-registrarsi con il token di iscrizione del suo cliente. Il proxy
    non ha modo di verificarlo da solo (non sa quali token di iscrizione
    esistono - solo il gestionale lo sa), quindi inoltra la richiesta cosi'
    com'e' al gestionale vero (AgentEnrollmentController) via Tailscale, e
    ritorna la risposta al PC senza modificarla. La macchina risultante
    comparirà in relay_machines al prossimo giro di
    /api/relay/control/machines/sync (entro 5 minuti) - fino ad allora il
    PC riceverà "non ancora attiva" dal license-check, che il ciclo leggero
    dell'agente ritenta da solo.
    """
    if not GESTIONALE_URL:
        raise ApiError(503, "Auto-registrazione non configurata su questo proxy (RELAY_GESTIONALE_URL mancante).")

    token = bearer_token(auth_header)
    if not token:
        raise ApiError(401, "Unauthorized.")

    request = urllib.request.Request(
        GESTIONALE_URL + "/api/agent/enroll",
        data=json.dumps(body).encode("utf-8"),
        method="POST",
        headers={
            "Content-Type": "application/json",
            "Accept": "application/json",
            "Authorization": f"Bearer {token}",
            **({"Host": GESTIONALE_HOST} if GESTIONALE_HOST else {}),
        },
    )
    try:
        with urllib.request.urlopen(request, timeout=15) as response:
            return json.loads(response.read().decode("utf-8")), response.status
    except urllib.error.HTTPError as exc:
        try:
            return json.loads(exc.read().decode("utf-8")), exc.code
        except (json.JSONDecodeError, UnicodeDecodeError):
            return {"message": "Errore dal gestionale."}, exc.code
    except urllib.error.URLError as exc:
        raise ApiError(502, f"Gestionale non raggiungibile: {exc.reason}") from exc


def handle_agent_store_report(
    conn: sqlite3.Connection, auth_header: str | None, body: dict[str, Any], remote_ip: str
) -> tuple[dict[str, Any], int]:
    machine = require_machine(conn, auth_header)

    report_uuid = str(body.get("uuid", ""))
    generated_at = str(body.get("generated_at", ""))
    content_sha256 = str(body.get("content_sha256", "")).lower()
    envelope = body.get("envelope")

    if not UUID_RE.match(report_uuid):
        raise ApiError(422, "Campo 'uuid' non valido.")
    if not generated_at:
        raise ApiError(422, "Campo 'generated_at' obbligatorio.")
    if not SHA256_RE.match(content_sha256):
        raise ApiError(422, "Campo 'content_sha256' non valido.")
    if not isinstance(envelope, dict) or not all(
        k in envelope for k in ("version", "wrapped_key", "nonce", "ciphertext")
    ):
        raise ApiError(422, "Campo 'envelope' non valido.")
    if len(str(envelope.get("ciphertext", ""))) > MAX_BODY_BYTES:
        raise ApiError(422, "Pacchetto troppo grande.")

    existing = conn.execute("SELECT * FROM relay_reports WHERE uuid = ?", (report_uuid,)).fetchone()
    if existing is not None:
        if existing["relay_machine_id"] != machine["id"]:
            raise ApiError(409, "Report identifier already used.")
        return {"status": "queued", "uuid": report_uuid}, 200

    conn.execute(
        """
        INSERT INTO relay_reports
            (uuid, relay_machine_id, content_sha256, envelope, received_ip, generated_at, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?)
        """,
        (report_uuid, machine["id"], content_sha256, json.dumps(envelope), remote_ip, generated_at, now_iso()),
    )
    # Azzera SUBITO la copia locale di run_full_check invece di aspettare
    # il prossimo relay:sync-machines (ogni 5 minuti, da Laravel) - senza
    # questo, l'agente chiede "devo fare la scansione?" ogni minuto
    # (Task Scheduler) e il proxy continuava a rispondere "sì" con lo
    # stesso flag vecchio per tutto l'intervallo, causando fino a 5
    # scansioni/report di fila invece di una sola (bug reale, segnalato:
    # "perché mandano tutti sti report al minuto"). Laravel lo azzera già
    # dal suo lato (Machine::markFullCheckCompleted(), chiamato da
    # PullRelayReports quando legge questo stesso report) - qui serve la
    # stessa cosa, ma SUBITO, per il PC che sta ancora interrogando il
    # proxy locale nel frattempo.
    conn.execute(
        "UPDATE relay_machines SET last_seen_at = ?, updated_at = ?, run_full_check = 0 WHERE id = ?",
        (now_iso(), now_iso(), machine["id"]),
    )
    conn.commit()

    return {"status": "queued", "uuid": report_uuid}, 201


def handle_control_sync_machines(conn: sqlite3.Connection, auth_header: str | None, body: dict[str, Any]) -> dict[str, Any]:
    require_control_token(auth_header)

    machines = body.get("machines")
    if not isinstance(machines, list) or not machines:
        raise ApiError(422, "Campo 'machines' obbligatorio.")

    required_keys = ("machine_id", "external_customer_id", "customer_name", "api_token_hash")

    synced_ids: list[str] = []
    for item in machines:
        if not isinstance(item, dict) or not all(k in item for k in required_keys):
            raise ApiError(422, "Ogni macchina richiede machine_id, external_customer_id, customer_name, api_token_hash.")

        machine_id = str(item["machine_id"])
        synced_ids.append(machine_id)
        conn.execute(
            """
            INSERT INTO relay_machines
                (machine_id, external_customer_id, customer_name, api_token_hash, active,
                 license_expires_at, encryption_public_key, run_full_check,
                 full_check_period_from, full_check_period_to, security_scan_interval_hours,
                 created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON CONFLICT(machine_id) DO UPDATE SET
                external_customer_id = excluded.external_customer_id,
                customer_name = excluded.customer_name,
                api_token_hash = excluded.api_token_hash,
                active = excluded.active,
                license_expires_at = excluded.license_expires_at,
                encryption_public_key = excluded.encryption_public_key,
                run_full_check = excluded.run_full_check,
                full_check_period_from = excluded.full_check_period_from,
                full_check_period_to = excluded.full_check_period_to,
                security_scan_interval_hours = excluded.security_scan_interval_hours,
                updated_at = excluded.updated_at
            """,
            (
                machine_id,
                int(item["external_customer_id"]),
                str(item["customer_name"]),
                str(item["api_token_hash"]).lower(),
                1 if item.get("active") else 0,
                item.get("license_expires_at"),
                item.get("encryption_public_key"),
                1 if item.get("run_full_check") else 0,
                item.get("full_check_period_from"),
                item.get("full_check_period_to"),
                item.get("security_scan_interval_hours"),
                now_iso(),
                now_iso(),
            ),
        )

    if body.get("replace") is True:
        placeholders = ",".join("?" for _ in synced_ids)
        conn.execute(
            f"UPDATE relay_machines SET active = 0, updated_at = ? WHERE machine_id NOT IN ({placeholders})",
            (now_iso(), *synced_ids),
        )

    conn.commit()

    return {"status": "ok", "synced": len(synced_ids)}


def handle_control_list_reports(conn: sqlite3.Connection, auth_header: str | None, limit: int) -> dict[str, Any]:
    require_control_token(auth_header)

    limit = min(max(limit, 1), 100)
    rows = conn.execute(
        """
        SELECT r.uuid, r.content_sha256, r.generated_at, r.envelope,
               m.machine_id, m.external_customer_id
        FROM relay_reports r
        JOIN relay_machines m ON m.id = r.relay_machine_id
        WHERE r.delivered_at IS NULL
        ORDER BY r.created_at ASC
        LIMIT ?
        """,
        (limit,),
    ).fetchall()

    reports = [
        {
            "uuid": row["uuid"],
            "machine_id": row["machine_id"],
            "external_customer_id": row["external_customer_id"],
            "content_sha256": row["content_sha256"],
            "generated_at": row["generated_at"],
            "envelope": json.loads(row["envelope"]),
        }
        for row in rows
    ]

    return {"reports": reports}


def handle_control_acknowledge(conn: sqlite3.Connection, auth_header: str | None, body: dict[str, Any]) -> dict[str, Any]:
    require_control_token(auth_header)

    uuids = body.get("uuids")
    if not isinstance(uuids, list) or not uuids:
        raise ApiError(422, "Campo 'uuids' obbligatorio.")

    placeholders = ",".join("?" for _ in uuids)
    cursor = conn.execute(
        f"UPDATE relay_reports SET delivered_at = ? WHERE uuid IN ({placeholders}) AND delivered_at IS NULL",
        (now_iso(), *uuids),
    )
    conn.commit()

    return {"status": "ok", "acknowledged": cursor.rowcount}


class RelayRequestHandler(BaseHTTPRequestHandler):
    server_version = "ZeniithRelay/1.0"

    def log_message(self, format: str, *args: Any) -> None:  # noqa: A002 - firma imposta da BaseHTTPRequestHandler
        # Nessun dato del pacchetto finisce mai nei log, solo metodo/path/stato.
        pass

    def do_GET(self) -> None:  # noqa: N802 - nome imposto da BaseHTTPRequestHandler
        self._dispatch("GET")

    def do_POST(self) -> None:  # noqa: N802
        self._dispatch("POST")

    def _dispatch(self, method: str) -> None:
        path = self.path.split("?", 1)[0]
        query = self.path.split("?", 1)[1] if "?" in self.path else ""

        try:
            body = self._read_json_body() if method == "POST" else {}
            auth_header = self.headers.get("Authorization")

            with get_db() as conn:
                if method == "POST" and path == "/api/relay/agent/license-check":
                    payload = handle_agent_license_check(conn, auth_header, body)
                    self._send_json(200, payload)
                elif method == "POST" and path == "/api/relay/agent/enroll":
                    payload, status = handle_agent_enroll(auth_header, body)
                    self._send_json(status, payload)
                elif method == "POST" and path == "/api/relay/agent/reports":
                    payload, status = handle_agent_store_report(conn, auth_header, body, self.client_address[0])
                    self._send_json(status, payload)
                elif method == "POST" and path == "/api/relay/control/machines/sync":
                    payload = handle_control_sync_machines(conn, auth_header, body)
                    self._send_json(200, payload)
                elif method == "GET" and path == "/api/relay/control/reports":
                    limit = int(dict(pair.split("=") for pair in query.split("&") if "=" in pair).get("limit", 25))
                    payload = handle_control_list_reports(conn, auth_header, limit)
                    self._send_json(200, payload)
                elif method == "POST" and path == "/api/relay/control/reports/acknowledge":
                    payload = handle_control_acknowledge(conn, auth_header, body)
                    self._send_json(200, payload)
                elif method == "GET" and path == "/up":
                    self._send_json(200, {"status": "ok"})
                else:
                    self._send_json(404, {"message": "Not found."})
        except ApiError as exc:
            self._send_json(exc.status, {"message": exc.message})
        except Exception:  # noqa: BLE001 - non deve mai far crashare il server
            self._send_json(500, {"message": "Internal error."})

    def _read_json_body(self) -> dict[str, Any]:
        length = int(self.headers.get("Content-Length", 0))
        if length <= 0:
            return {}
        if length > MAX_BODY_BYTES:
            raise ApiError(413, "Corpo della richiesta troppo grande.")
        raw = self.rfile.read(length)
        try:
            data = json.loads(raw)
        except json.JSONDecodeError as exc:
            raise ApiError(400, "JSON non valido.") from exc
        if not isinstance(data, dict):
            raise ApiError(400, "Corpo della richiesta non valido.")
        return data

    def _send_json(self, status: int, payload: dict[str, Any]) -> None:
        body = json.dumps(payload).encode()
        self.send_response(status)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)


def main() -> None:
    if not CONTROL_TOKEN:
        raise SystemExit("RELAY_CONTROL_TOKEN non impostato: imposta la variabile d'ambiente prima di avviare.")

    init_db()
    server = ThreadingHTTPServer((LISTEN_HOST, LISTEN_PORT), RelayRequestHandler)
    print(f"Relay proxy in ascolto su {LISTEN_HOST}:{LISTEN_PORT} (db: {DB_PATH})")
    server.serve_forever()


if __name__ == "__main__":
    main()
