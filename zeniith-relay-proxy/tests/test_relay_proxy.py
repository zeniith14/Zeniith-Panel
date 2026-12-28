from __future__ import annotations

import hashlib
import sqlite3
import sys
import unittest
from pathlib import Path
from unittest.mock import Mock, patch

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT))

import relay_proxy as relay  # noqa: E402


class RelayProxyTest(unittest.TestCase):
    def setUp(self) -> None:
        relay.CONTROL_TOKEN = "relay-control-secret"
        self.conn = sqlite3.connect(":memory:")
        self.conn.row_factory = sqlite3.Row
        relay.create_schema(self.conn)

    def tearDown(self) -> None:
        self.conn.close()

    def _auth(self, token: str) -> str:
        return f"Bearer {token}"

    def test_control_sync_upserts_machines_and_can_deactivate_missing_ones(self) -> None:
        result = relay.handle_control_sync_machines(
            self.conn,
            self._auth("relay-control-secret"),
            {
                "replace": True,
                "machines": [
                    {
                        "machine_id": "pc-de-vivo-01",
                        "external_customer_id": 83,
                        "customer_name": "De Prova S.R.L.",
                        "api_token_hash": hashlib.sha256(b"machine-secret").hexdigest(),
                        "active": True,
                    }
                ],
            },
        )

        self.assertEqual(result, {"status": "ok", "synced": 1})

        row = self.conn.execute("SELECT * FROM relay_machines WHERE machine_id = ?", ("pc-de-vivo-01",)).fetchone()
        self.assertEqual(row["customer_name"], "De Prova S.R.L.")
        self.assertEqual(row["active"], 1)

    def test_control_sync_carries_the_run_full_check_flag_to_the_license_check_response(self) -> None:
        relay.handle_control_sync_machines(
            self.conn,
            self._auth("relay-control-secret"),
            {
                "machines": [
                    {
                        "machine_id": "pc-de-vivo-01",
                        "external_customer_id": 83,
                        "customer_name": "De Prova S.R.L.",
                        "api_token_hash": hashlib.sha256(b"machine-secret").hexdigest(),
                        "active": True,
                        "run_full_check": True,
                    }
                ],
            },
        )

        license_payload = relay.handle_agent_license_check(self.conn, self._auth("machine-secret"), {})

        # L'unico modo per far arrivare "manda ora i dati" a una macchina
        # dietro il relay (nessuna connessione in entrata verso il cliente):
        # il gestionale lo scrive con relay:sync-machines, l'agente lo legge
        # qui al prossimo controllo.
        self.assertTrue(license_payload["run_full_check"])

        # Un secondo sync senza il flag (il gestionale l'ha già tolto dopo
        # aver ricevuto la scansione completa) lo deve azzerare di nuovo.
        relay.handle_control_sync_machines(
            self.conn,
            self._auth("relay-control-secret"),
            {
                "machines": [
                    {
                        "machine_id": "pc-de-vivo-01",
                        "external_customer_id": 83,
                        "customer_name": "De Prova S.R.L.",
                        "api_token_hash": hashlib.sha256(b"machine-secret").hexdigest(),
                        "active": True,
                        "run_full_check": False,
                    }
                ],
            },
        )
        license_payload = relay.handle_agent_license_check(self.conn, self._auth("machine-secret"), {})
        self.assertFalse(license_payload["run_full_check"])

    def test_control_sync_carries_the_full_check_period_to_the_license_check_response(self) -> None:
        """Machine::requestFullCheck($from, $to) lato gestionale - il
        periodo scelto per "manda ora i dati" deve arrivare all'agente
        dietro il relay esattamente come run_full_check."""
        relay.handle_control_sync_machines(
            self.conn,
            self._auth("relay-control-secret"),
            {
                "machines": [
                    {
                        "machine_id": "pc-de-vivo-01",
                        "external_customer_id": 83,
                        "customer_name": "De Prova S.R.L.",
                        "api_token_hash": hashlib.sha256(b"machine-secret").hexdigest(),
                        "active": True,
                        "run_full_check": True,
                        "full_check_period_from": "2026-09-01",
                        "full_check_period_to": "2026-09-15",
                    }
                ],
            },
        )

        license_payload = relay.handle_agent_license_check(self.conn, self._auth("machine-secret"), {})

        self.assertEqual(license_payload["full_check_period_from"], "2026-09-01")
        self.assertEqual(license_payload["full_check_period_to"], "2026-09-15")

    def test_control_sync_carries_the_security_scan_interval_to_the_license_check_response(self) -> None:
        """Customer::security_scan_interval_hours lato gestionale - il
        tecnico decide ogni quante ore scansionare, deve arrivare
        all'agente dietro il relay."""
        relay.handle_control_sync_machines(
            self.conn,
            self._auth("relay-control-secret"),
            {
                "machines": [
                    {
                        "machine_id": "pc-de-vivo-01",
                        "external_customer_id": 83,
                        "customer_name": "De Prova S.R.L.",
                        "api_token_hash": hashlib.sha256(b"machine-secret").hexdigest(),
                        "active": True,
                        "security_scan_interval_hours": 12,
                    }
                ],
            },
        )

        license_payload = relay.handle_agent_license_check(self.conn, self._auth("machine-secret"), {})

        self.assertEqual(license_payload["security_scan_interval_hours"], 12)

    def test_full_check_period_defaults_to_none_when_not_sent(self) -> None:
        relay.handle_control_sync_machines(
            self.conn,
            self._auth("relay-control-secret"),
            {
                "machines": [
                    {
                        "machine_id": "pc-de-vivo-01",
                        "external_customer_id": 83,
                        "customer_name": "De Prova S.R.L.",
                        "api_token_hash": hashlib.sha256(b"machine-secret").hexdigest(),
                        "active": True,
                    }
                ],
            },
        )

        license_payload = relay.handle_agent_license_check(self.conn, self._auth("machine-secret"), {})

        self.assertIsNone(license_payload["full_check_period_from"])
        self.assertIsNone(license_payload["full_check_period_to"])

    def test_control_sync_rejects_an_invalid_token(self) -> None:
        with self.assertRaises(relay.ApiError) as ctx:
            relay.handle_control_sync_machines(
                self.conn, self._auth("wrong-token"), {"machines": [{}]}
            )
        self.assertEqual(ctx.exception.status, 401)

    def test_agent_can_check_license_and_queue_an_opaque_envelope(self) -> None:
        relay.handle_control_sync_machines(
            self.conn,
            self._auth("relay-control-secret"),
            {
                "machines": [
                    {
                        "machine_id": "pc-de-vivo-01",
                        "external_customer_id": 83,
                        "customer_name": "De Prova S.R.L.",
                        "api_token_hash": hashlib.sha256(b"machine-secret").hexdigest(),
                        "active": True,
                        "encryption_public_key": "PUBLIC KEY",
                    }
                ],
            },
        )

        license_payload = relay.handle_agent_license_check(self.conn, self._auth("machine-secret"), {})
        self.assertEqual(license_payload["customer_id"], 83)
        self.assertEqual(license_payload["machine_id"], "pc-de-vivo-01")
        self.assertEqual(license_payload["encryption_public_key"], "PUBLIC KEY")

        envelope = {
            "version": 1,
            "wrapped_key": "d3JhcHBlZA==",
            "nonce": "MTIzNDU2Nzg5MDEy",
            "ciphertext": "b3BhcXVlLWNpcGhlcnRleHQ=",
        }
        report_uuid = "11111111-2222-3333-4444-555555555555"
        payload, status = relay.handle_agent_store_report(
            self.conn,
            self._auth("machine-secret"),
            {
                "uuid": report_uuid,
                "generated_at": "2026-09-01T10:00:00+00:00",
                "content_sha256": hashlib.sha256(b"plaintext").hexdigest(),
                "envelope": envelope,
            },
            "203.0.113.5",
        )
        self.assertEqual(status, 201)
        self.assertEqual(payload, {"status": "queued", "uuid": report_uuid})

        listed = relay.handle_control_list_reports(self.conn, self._auth("relay-control-secret"), 25)
        self.assertEqual(len(listed["reports"]), 1)
        self.assertEqual(listed["reports"][0]["uuid"], report_uuid)
        self.assertEqual(listed["reports"][0]["envelope"], envelope)

        acknowledged = relay.handle_control_acknowledge(
            self.conn, self._auth("relay-control-secret"), {"uuids": [report_uuid]}
        )
        self.assertEqual(acknowledged, {"status": "ok", "acknowledged": 1})

        listed_again = relay.handle_control_list_reports(self.conn, self._auth("relay-control-secret"), 25)
        self.assertEqual(listed_again["reports"], [])

    def test_storing_a_report_clears_the_local_run_full_check_flag_immediately(self) -> None:
        # Bug reale: senza questo, il PC chiede "devo fare la scansione?" al
        # proxy ogni minuto (Task Scheduler) e il proxy rispondeva "sì" con
        # la stessa copia locale del flag fino al prossimo relay:sync-machines
        # (ogni 5 minuti, da Laravel) - fino a 5 scansioni/report di fila
        # invece di una sola (segnalato: "perché mandano tutti sti report al
        # minuto").
        relay.handle_control_sync_machines(
            self.conn,
            self._auth("relay-control-secret"),
            {
                "machines": [
                    {
                        "machine_id": "pc-de-vivo-01",
                        "external_customer_id": 83,
                        "customer_name": "De Prova S.R.L.",
                        "api_token_hash": hashlib.sha256(b"machine-secret").hexdigest(),
                        "active": True,
                        "run_full_check": True,
                    }
                ],
            },
        )

        license_payload = relay.handle_agent_license_check(self.conn, self._auth("machine-secret"), {})
        self.assertTrue(license_payload["run_full_check"])

        relay.handle_agent_store_report(
            self.conn,
            self._auth("machine-secret"),
            {
                "uuid": "11111111-2222-3333-4444-555555555555",
                "generated_at": "2026-09-01T10:00:00+00:00",
                "content_sha256": hashlib.sha256(b"plaintext").hexdigest(),
                "envelope": {"version": 1, "wrapped_key": "a", "nonce": "b", "ciphertext": "c"},
            },
            "203.0.113.5",
        )

        # Il PROSSIMO controllo leggero (un minuto dopo) non deve più dire
        # "sì" - senza aspettare il prossimo sync da Laravel.
        license_payload_after = relay.handle_agent_license_check(self.conn, self._auth("machine-secret"), {})
        self.assertFalse(license_payload_after["run_full_check"])

    def test_agent_reports_rejects_a_second_machine_reusing_the_same_uuid(self) -> None:
        relay.handle_control_sync_machines(
            self.conn,
            self._auth("relay-control-secret"),
            {
                "machines": [
                    {
                        "machine_id": "pc-01",
                        "external_customer_id": 1,
                        "customer_name": "Cliente Uno",
                        "api_token_hash": hashlib.sha256(b"token-1").hexdigest(),
                        "active": True,
                    },
                    {
                        "machine_id": "pc-02",
                        "external_customer_id": 2,
                        "customer_name": "Cliente Due",
                        "api_token_hash": hashlib.sha256(b"token-2").hexdigest(),
                        "active": True,
                    },
                ],
            },
        )

        envelope = {"version": 1, "wrapped_key": "a", "nonce": "b", "ciphertext": "c"}
        same_uuid = "11111111-2222-3333-4444-555555555555"
        body = {
            "uuid": same_uuid,
            "generated_at": "2026-09-01T10:00:00+00:00",
            "content_sha256": hashlib.sha256(b"x").hexdigest(),
            "envelope": envelope,
        }

        relay.handle_agent_store_report(self.conn, self._auth("token-1"), body, "203.0.113.5")

        with self.assertRaises(relay.ApiError) as ctx:
            relay.handle_agent_store_report(self.conn, self._auth("token-2"), body, "203.0.113.6")
        self.assertEqual(ctx.exception.status, 409)

    def test_inactive_machine_is_rejected(self) -> None:
        relay.handle_control_sync_machines(
            self.conn,
            self._auth("relay-control-secret"),
            {
                "machines": [
                    {
                        "machine_id": "pc-disabled",
                        "external_customer_id": 9,
                        "customer_name": "Cliente Sospeso",
                        "api_token_hash": hashlib.sha256(b"disabled-secret").hexdigest(),
                        "active": False,
                    }
                ],
            },
        )

        with self.assertRaises(relay.ApiError) as ctx:
            relay.handle_agent_license_check(self.conn, self._auth("disabled-secret"), {})
        self.assertEqual(ctx.exception.status, 401)

    def test_enroll_forwards_the_request_to_the_gestionale_and_relays_the_response(self) -> None:
        response = Mock()
        response.status = 200
        response.read.return_value = b'{"api_token": "zna_new", "machine_id": "PC-99", "customer_id": 83}'
        response.__enter__ = Mock(return_value=response)
        response.__exit__ = Mock(return_value=False)

        with patch.object(relay, "GESTIONALE_URL", "http://100.64.0.1"), \
             patch("relay_proxy.urllib.request.urlopen", return_value=response) as urlopen:
            payload, status = relay.handle_agent_enroll(
                self._auth("token-di-iscrizione"), {"hostname": "PC-99", "platform": "windows"},
            )

        self.assertEqual(status, 200)
        self.assertEqual(payload, {"api_token": "zna_new", "machine_id": "PC-99", "customer_id": 83})
        request = urlopen.call_args.args[0]
        self.assertEqual(request.full_url, "http://100.64.0.1/api/agent/enroll")
        self.assertEqual(request.get_header("Authorization"), "Bearer token-di-iscrizione")

    def test_enroll_sends_the_host_header_when_the_gestionale_uses_name_based_virtual_hosts(self) -> None:
        """Confermato in produzione: il gestionale (nginx/openresty) fa
        virtual host per nome - un IP Tailscale nudo, senza questo header,
        rischia di finire sul vhost sbagliato."""
        response = Mock()
        response.status = 200
        response.read.return_value = b'{"api_token": "zna_new"}'
        response.__enter__ = Mock(return_value=response)
        response.__exit__ = Mock(return_value=False)

        with patch.object(relay, "GESTIONALE_URL", "http://100.64.0.39"), \
             patch.object(relay, "GESTIONALE_HOST", "zeniith.panel.local"), \
             patch("relay_proxy.urllib.request.urlopen", return_value=response) as urlopen:
            relay.handle_agent_enroll(self._auth("token-di-iscrizione"), {"hostname": "PC-99"})

        request = urlopen.call_args.args[0]
        self.assertEqual(request.get_header("Host"), "zeniith.panel.local")

    def test_enroll_relays_an_error_response_from_the_gestionale(self) -> None:
        import urllib.error

        error = urllib.error.HTTPError("http://100.64.0.1/api/agent/enroll", 401, "Unauthorized", None, None)
        error.read = Mock(return_value=b'{"message": "Unauthorized."}')

        with patch.object(relay, "GESTIONALE_URL", "http://100.64.0.1"), \
             patch("relay_proxy.urllib.request.urlopen", side_effect=error):
            payload, status = relay.handle_agent_enroll(self._auth("token-invalido"), {"hostname": "PC-99"})

        self.assertEqual(status, 401)
        self.assertEqual(payload, {"message": "Unauthorized."})

    def test_enroll_fails_clearly_when_the_proxy_has_no_gestionale_url_configured(self) -> None:
        with patch.object(relay, "GESTIONALE_URL", ""):
            with self.assertRaises(relay.ApiError) as ctx:
                relay.handle_agent_enroll(self._auth("token-di-iscrizione"), {"hostname": "PC-99"})

        self.assertEqual(ctx.exception.status, 503)

    def test_enroll_requires_a_bearer_token(self) -> None:
        with patch.object(relay, "GESTIONALE_URL", "http://100.64.0.1"):
            with self.assertRaises(relay.ApiError) as ctx:
                relay.handle_agent_enroll(None, {"hostname": "PC-99"})

        self.assertEqual(ctx.exception.status, 401)


if __name__ == "__main__":
    unittest.main()
