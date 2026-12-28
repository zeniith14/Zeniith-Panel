# Zeniith Panel - Guida completa

Un solo file con tutto: cos'è, come si installa, come funziona ogni pezzo (gestionale
Laravel, bot Audit Centralizzato in Python, sincronizzazione Danea), e come si tolgono
i dati finti quando si passa in produzione.

---

## Indice

1. [Cos'è, in breve](#1-cosè-in-breve)
2. [Deploy su una VM Debian/Ubuntu (homelab)](#2-deploy-su-una-vm-debianubuntu-homelab)
3. [Installazione del gestionale (Laravel)](#3-installazione-del-gestionale-laravel)
4. [Come funziona il gestionale](#4-come-funziona-il-gestionale)
5. [Il bot Audit Centralizzato (Python)](#5-il-bot-audit-centralizzato-python)
6. [Sincronizzazione Danea → SQL](#6-sincronizzazione-danea--sql)
7. [Come togliere tutti i dati finti](#7-come-togliere-tutti-i-dati-finti)
8. [Novità: alert, revisione Audit, agente Windows](#8-novità-alert-revisione-audit-agente-windows)
9. [Proposta: restyling dell'interfaccia](#9-proposta-restyling-dellinterfaccia)
10. [Permessi più granulari per gli ordini di lavoro](#10-permessi-più-granulari-per-gli-ordini-di-lavoro)
11. [Ristrutturazione CRM: mappa, ordini di lavoro, calendario](#11-ristrutturazione-crm-mappa-ordini-di-lavoro-calendario)
12. [Monitoraggio accessi Windows e ore rilevate](#12-monitoraggio-accessi-windows-e-ore-rilevate)
13. [Zeniith Agent unificato: raccolta locale, Safety Scanner integrato, auto-registrazione](#13-zeniith-agent-unificato-raccolta-locale-safety-scanner-integrato-auto-registrazione)
14. [Il processo del report mensile: dal bot al cliente](#14-il-processo-del-report-mensile-dal-bot-al-cliente)

---

## 1. Cos'è, in breve

Zeniith Panel è composto da **quattro pezzi separati** che si parlano via API:

| Pezzo | Tecnologia | Dove gira | Cosa fa |
|---|---|---|---|
| **Gestionale** | Laravel 12 / PHP, Blade, Alpine.js | Server web (o il tuo PC in sviluppo) | Anagrafica clienti/sedi, ordini di lavoro, permessi utenti, diagnostica di rete, storico report |
| **Bot Audit Centralizzato** | Python | Una VM Debian (o qualunque macchina con accesso a Zabbix) | Controlla lo stato dei PC/apparati dei clienti (Zabbix) e la sicurezza dei loro domini (OSINT), carica una bozza sul gestionale - l'invio via email parte solo dopo revisione/approvazione lì (a mano o automatica, vedi sotto) |
| **Demone sync Danea** | Python | Il PC dove gira Danea Easyfatt (Windows) | Legge l'anagrafica clienti da Danea e la tiene allineata nel gestionale |
| **Agente Windows + relay cliente** | EXE Windows + proxy cifrato | Un Windows Server/DC e una piccola VM per cliente | Raccoglie inventario AD e gli eventi inoltrati dai PC; invia solo dati cifrati. Il report finale resta HTML; l'eventuale PDF viene salvato manualmente dal browser |

Il gestionale Laravel è **sempre la fonte di verità**: gli altri pezzi gli chiedono
"cosa devo fare per questo cliente" invece di decidere per conto loro.

---

## 2. Deploy su una VM Debian/Ubuntu (homelab)

Metodo: una VM dedicata (Debian 12 o Ubuntu 22.04+, vanno bene entrambe) con Docker
dentro. Il gestionale gira in container (PHP-FPM + Nginx + MySQL + il reverse proxy) -
facile da aggiornare (`git pull` + un comando) e non "sporca" il sistema operativo
della VM con PHP/Composer/Node installati a mano.

### 2.1 Creare la VM

**Se usi Proxmox**, da shell del nodo (non serve passare dall'interfaccia grafica):

```bash
VMID=200                # un numero libero, controlla con "qm list"
STORAGE=local-lvm       # nome vero: "pvesm status"
BRIDGE=vmbr0             # nome vero: "ip link show"

cd /var/lib/vz/template/iso
wget https://cloud.debian.org/images/cloud/bookworm/latest/debian-12-generic-amd64.qcow2

qm create $VMID --name zeniith-panel --memory 4096 --cores 2 --net0 virtio,bridge=$BRIDGE
qm importdisk $VMID debian-12-generic-amd64.qcow2 $STORAGE
qm set $VMID --scsihw virtio-scsi-pci --scsi0 $STORAGE:vm-$VMID-disk-0
qm set $VMID --ide2 $STORAGE:cloudinit
qm set $VMID --boot order=scsi0
qm set $VMID --serial0 socket --vga serial0
qm resize $VMID scsi0 20G
qm set $VMID --ciuser tuoutente --cipassword 'UnaPasswordVera!' --ipconfig0 ip=dhcp
qm start $VMID
```

Trova l'IP assegnato (aspetta 20-30 secondi dopo l'avvio):
```bash
qm guest cmd $VMID network-get-interfaces
```

**Con qualunque altro hypervisor/hosting** (VMware, VirtualBox, un VPS...): basta una
VM Debian 12 o Ubuntu 22.04+ con almeno 2 CPU, 4 GB di RAM, 20 GB di disco, accessibile
via SSH - il resto della guida è identico, non cambia nulla.

Nota: se l'immagine che usi è basata su cloud-init (come il comando sopra) e al primo
`ssh tuoutente@<ip>` ricevi `Permission denied (publickey)`, è perché quell'immagine
accetta solo login con chiave, non password - vai in console (non SSH, lì non entri
ancora) e in `/etc/ssh/sshd_config` metti `PasswordAuthentication yes`, poi
`sudo systemctl restart ssh`. Con un'installazione classica da ISO questo non capita.

### 2.2 Installare Docker sulla VM

```bash
sudo apt update && sudo apt upgrade -y
curl -fsSL https://get.docker.com | sudo sh
sudo usermod -aG docker $USER
```
Esci e rientra in SSH perché il gruppo `docker` abbia effetto (`exit`, poi `ssh` di
nuovo), quindi verifica:
```bash
docker --version
docker compose version
```

### 2.3 Installare il gestionale (prima volta)

```bash
sudo apt install -y git
git clone https://github.com/zeniith14/Zeniith-Panel.git
cd zeniith-isp-panel
cp .env.example .env
```

Non serve aprire `.env`: `APP_KEY` si genera da sola al primo avvio se è
vuota, e database + utente root si configurano dal browser tra un attimo
(wizard di installazione). `.env.example` ha già `DB_HOST=db` pronto per il
MySQL del docker-compose - se invece vuoi un database cloud/esterno, potrai
sceglierlo direttamente nel wizard senza toccare questo file.

### 2.4 Attivarlo

```bash
docker compose up -d --build
docker compose --profile build run --rm node   # compila CSS/JS (Vite), solo la prima volta
docker compose exec app composer install --no-dev --optimize-autoloader
```

Da qui **non lanciare** `migrate`, `db:seed` né creare un utente root a mano: se li
lanci comunque non succede niente di male, ma sono esattamente i passi che il wizard
di installazione (sezione 2.4-bis, dopo aver configurato il proxy) fa per te dal
browser, incluso l'avviso sulla differenza fra seed dei soli permessi e seed con dati
demo.

**Verifica che sia partito tutto correttamente:**
```bash
docker compose ps
```
Dovresti vedere `zeniith_app`, `zeniith_nginx`, `zeniith_proxy`, `zeniith_db` tutti con
stato `Up` (o `Up (healthy)` per `zeniith_db`). Se qualcosa non è `Up`, guarda cosa dice:
```bash
docker compose logs app     # es. errori di composer/PHP
docker compose logs db      # es. la password MySQL non corrisponde a quella nel .env
```

A questo punto il gestionale gira, ma **non è ancora raggiungibile da un browser**: il
container `nginx` non pubblica nessuna porta di proposito, ci si arriva solo passando
dal reverse proxy - prossimo passo. Il wizard di installazione (database + utente root)
si fa DOPO, una volta configurato il proxy (sezione 2.4-bis), dal browser.

⚠️ **Per aggiungere altre persone al team** (bottone "Aggiungi persona al team" in
Gestione utenti, vedi sezione 9) serve `MAIL_MAILER=smtp` configurato nel `.env` con le
credenziali del vostro provider - quella pagina manda un'email con il link per scegliere
la password. Con `MAIL_MAILER=log` (il default, utile solo per provare in locale) l'email
non parte davvero: finisce solo scritta in `storage/logs/laravel.log`.

### 2.5 Aggiornare il gestionale (dopo un `git pull`)

Stessa cartella dove hai clonato al passo 2.3:
```bash
cd zeniith-isp-panel
git status --short
git pull --ff-only
docker compose build --pull app scheduler
docker compose up -d
docker compose exec app composer install --no-dev --optimize-autoloader
docker compose --profile build run --rm node
docker compose exec app php artisan migrate --force
docker compose exec app php artisan db:seed --class=PermissionSeeder --force
docker compose exec app php artisan optimize:clear
docker compose exec app php artisan config:cache
docker compose exec app php artisan view:cache
docker compose restart app nginx scheduler
docker compose ps
docker compose logs --tail=100 app scheduler
```

`git status --short` deve essere controllato prima del pull: se mostra modifiche fatte
direttamente sul server, non sovrascriverle. Il container `scheduler` è indispensabile
per alert, macchine offline e invii pianificati dei report.

### 2.6 Configurare il proxy (Nginx Proxy Manager)

Unico punto d'ingresso da fuori la VM: gestisce dominio e certificato SSL, poi inoltra
al container `nginx` dell'app sulla rete Docker interna - nessuno può bypassarlo e
arrivare dritto all'app.

1. Apri `http://<ip-della-vm>:81` nel browser - è già partito insieme al resto al
   passo 2.4.
2. Login di default: `admin@example.com` / `changeme`. Te lo chiede di cambiare subito
   (email e password vere) al primo accesso.
3. Menu **Proxy Hosts** → **Add Proxy Host**:

   | Campo | Valore |
   |---|---|
   | Domain Names | il dominio/sottodominio (es. `gestionale.tuodominio.it`), o l'IP/nome locale della VM se lo usi solo in LAN |
   | Scheme | `http` |
   | Forward Hostname / IP | `nginx` *(il nome del servizio nel docker-compose, non un indirizzo IP)* |
   | Forward Port | `80` |

4. **Solo se hai un dominio pubblico vero**, tab **SSL** → "Request a new SSL
   Certificate" → spunta **Force SSL** e **HTTP/2 Support** → Save. Serve che le porte
   80/443 della VM siano raggiungibili da Internet (per la verifica automatica del
   dominio da parte di Let's Encrypt). Se lo usi solo in rete locale, salta questo
   tab - funziona lo stesso via HTTP, senza lucchetto.
5. Aggiorna `APP_URL` nel `.env` del gestionale con l'indirizzo vero (es.
   `https://gestionale.tuodominio.it`, senza porta), poi:
   ```bash
   docker compose exec app php artisan config:clear
   ```

### 2.4-bis Completare l'installazione dal browser

Ora che l'app è raggiungibile (passo precedente), aprila nel browser: ti porta
automaticamente al wizard di installazione (`/install`), in tre passi:

1. **Database** - scegli MySQL (locale, host `db` - già quello di default), MySQL/MariaDB
   cloud, oppure PostgreSQL su un provider gratuito come Supabase o Neon. Il wizard testa
   la connessione per davvero prima di salvarla, poi lancia da solo `migrate` + il seed dei
   soli permessi (equivalente a `php artisan db:seed --class=PermissionSeeder --force`,
   **mai** quello con i dati demo).
2. **Plugin** - scegli quali attivare; si possono cambiare dopo da Sistema → Plugin.
3. **Utente root** - nome, email, password: è l'unico modo per crearlo. Una volta fatto,
   il wizard si chiude per sempre - nessun modo di tornarci o crearne un secondo da qui.

Se preferisci comunque farlo da riga di comando (es. per uno script di deploy
automatizzato) resta possibile: `docker compose exec app php artisan migrate --force`,
poi `php artisan db:seed --class=PermissionSeeder --force`, poi registra un utente da
`/register` e promuovilo con `docker compose exec app php artisan user:make-root
tu@tuodominio.it` - in quel caso il wizard si accorge che il database è già pronto e
non compare più.

`bootstrap/app.php` è già configurato per fidarsi degli header che Nginx Proxy Manager
inoltra (`trustProxies`, sugli intervalli di IP privati) - non serve altro perché
Laravel generi correttamente link `https://` una volta dietro il proxy.

Da questo momento il gestionale è raggiungibile all'indirizzo che hai messo in
"Domain Names" al passo 3.

### 2.7 File coinvolti in questo progetto

- `Dockerfile` - immagine PHP-FPM con le estensioni che Laravel richiede (pdo_mysql,
  gd, zip, intl, ecc.). Il codice dell'app **non** viene copiato dentro l'immagine: è
  montato come volume da `docker-compose.yml`, così un aggiornamento non richiede di
  ricostruire l'immagine (serve solo se cambiano le dipendenze di sistema nel
  Dockerfile stesso, cosa rara).
- `docker-compose.yml` - sei servizi: `app` (PHP-FPM), `nginx` (serve l'app, senza
  porte pubblicate - raggiungibile solo dagli altri container), `proxy` (Nginx Proxy
  Manager, l'unico con porte pubblicate: 80/443 per il traffico, 81 per il suo
  pannello di amministrazione), `db` (MySQL), `scheduler` (fa girare i comandi
  pianificati di Laravel - `php artisan schedule:work` sempre acceso, non serve un
  cron di sistema sulla VM), più un servizio `node` "usa e getta" (attivo solo con
  `--profile build`) per compilare gli asset senza dover installare Node.js sulla VM.
- `docker/nginx.conf` - configurazione minima: instrada le richieste `.php` a
  `app:9000` (PHP-FPM), serve tutto il resto come file statico, blocca l'accesso
  diretto a file nascosti come `.env`.

### 2.8 Il bot Audit Centralizzato e il demone Danea

Questi due restano **fuori da Docker**, di proposito: girano su macchine diverse
(rispettivamente una VM che raggiunge lo Zabbix reale, e il PC Windows dove è
installato Danea Easyfatt) - vedi [sezione 5](#5-il-bot-audit-centralizzato-python) e
[sezione 6](#6-sincronizzazione-danea--sql) per la loro installazione, che non cambia
rispetto a prima. L'unica cosa da aggiornare è `LARAVEL_API_URL` nel loro `.env`,
puntato all'indirizzo pubblico configurato in Nginx Proxy Manager (es.
`https://gestionale.tuodominio.it/api`) invece che a `127.0.0.1`.
## 3. Installazione del gestionale (Laravel)

Requisiti: PHP 8.4+, Composer, Node.js/npm.

```bash
git clone <questo-repository> gestionale
cd gestionale

composer install
npm install

cp .env.example .env
php artisan key:generate
```

Apri `.env` e controlla/imposta almeno:

- `APP_URL` - l'indirizzo con cui raggiungerai il gestionale.
- `DB_CONNECTION` - di default è `sqlite` (zero configurazione, va bene anche in
  produzione per un carico piccolo/medio); se preferisci MySQL/Postgres, cambia qui.
- `AUDIT_INGEST_TOKEN` - token segreto per far parlare il bot Audit con questo
  gestionale (vedi [sezione 5](#5-il-bot-audit-centralizzato-python)).
- `DANEA_SYNC_TOKEN` - token segreto per far parlare il demone Danea con questo
  gestionale (vedi [sezione 6](#6-sincronizzazione-danea--sql)).

**Non sono API da "creare" da qualche parte**: sono semplicemente due stringhe segrete
a caso, che tu stesso inventi e scrivi **uguali identiche in due file `.env` diversi**
(quello del gestionale, e quello dello script Python corrispondente) - è così che i due
si riconoscono a vicenda. Per generarne una sicura invece di inventartela a mano:
```bash
openssl rand -hex 32
```
(su Windows, se non hai `openssl`, va bene anche una stringa lunga e casuale scritta a
mano - l'importante è che sia difficile da indovinare e uguale nei due `.env`).

Poi:

```bash
php artisan migrate        # crea le tabelle
npm run build               # compila CSS/JS (o "npm run dev" per sviluppo con hot-reload)
```

**Creare il primo utente root** (root = vede/fa tutto, bypassa i permessi):

```bash
php artisan tinker --execute "App\Models\User::create(['name' => 'Il Tuo Nome', 'email' => 'tu@tuodominio.it', 'password' => bcrypt('una-password-vera'), 'role' => 'root']);"
```

Oppure, se hai già un utente registrato tramite il form di registrazione e vuoi solo
promuoverlo a root:

```bash
php artisan user:make-root tu@tuodominio.it
```

Avvio in sviluppo:

```bash
php artisan serve      # http://127.0.0.1:8000
```

In produzione, punta il webserver (Nginx/Apache) alla cartella `public/`, come in
qualunque progetto Laravel - non serve altro di specifico per questo progetto.

---

## 4. Come funziona il gestionale

### Struttura dati principale

```
Customer (cliente)
  └── CustomerSite (sede) - un cliente può avere più sedi fisiche
        ├── IpAssignment        - credenziali PPPoE / IP statico della sede
        ├── AssetAssignment     - apparati (router, ONT, antenna...) installati lì
        ├── WorkOrder           - ordini di lavoro/interventi per quella sede
        └── zabbix_url / zabbix_host_group / radius_username
            (parametri di diagnostica rete, PER SEDE - non per cliente:
            un cliente con più sedi ha PC diversi in luoghi diversi)
```

### Moduli principali

- **Clienti** (`/clients`) - anagrafica, elenco sedi, tab "Sedi e servizi" / "Ordini di
  lavoro" / "Credenziali PPPoE-IP" / "Audit & Sicurezza" / "Apparati installati".
- **Ordini di lavoro** (`/work-orders`) - board Kanban con drag & drop reale (cambia lo
  stato dell'intervento trascinando la card) + vista calendario.
- **Ticket** (`/tickets`, plugin `panel/helpdesk`) - assistenza clienti dentro il pannello,
  senza programmi esterni: kanban ed elenco, conversazione con note interne e allegati,
  tempo lavorato, attività da fare, collegamento a cliente, sede, servizio e ordini di
  lavoro. Una risposta parte per email solo se l'operatore lo sceglie; una nota interna
  non esce mai dal pannello.
  - *Configurazione* (permesso `tickets.configure`): team con orario di lavoro e regola di
    assegnazione, stati della kanban, tipologie, tempi SLA e casella email. Le scadenze
    contano solo le ore di lavoro del team e si fermano negli stati "in attesa".
  - *Ricezione via email*: ogni team può avere una casella IMAP. Lo scheduler la legge ogni
    minuto (`php artisan helpdesk:fetch-mail`): un'email nuova apre un ticket, la risposta a
    una nostra email torna nel ticket giusto. I messaggi restano nella casella così come sono
    e quelli arrivati prima del collegamento non vengono importati.
  - Per spedire le risposte serve un `MAIL_MAILER` vero nel `.env`: con `log` non parte nulla.
- **Diagnostica Rete** (`/clients/{id}/diagnostics`) - mostra, per ogni sede
  configurata, i dati live da Zabbix (uptime, CPU, traffico) e FreeRADIUS (sessione
  PPPoE attiva, IP assegnato). Si configura dalla scheda cliente, bottone
  "Zabbix/RADIUS" su ogni sede.
- **Gestione utenti / Azioni e permessi** (`/admin/users`, `/admin/roles`) - un utente
  è o **root** (tutto sbloccato) o ha una o più **azioni** (es. "Tecnico"), ognuna un
  insieme di permessi granulari per modulo (vedere/creare/modificare/eliminare).
- **Network Status** (`/network-status`) - stato operativo: sedi attive, servizi in
  provisioning, allarmi, workorder aperti.
- **Mappa clienti** (`/map`) - tutte le sedi geolocalizzate su mappa (Leaflet).
- **Tutorial interattivo** - bottone "Tutorial" in alto su ogni pagina: spiega passo
  passo gli elementi della pagina corrente (evidenziazione + tooltip).

### Permessi

Il catalogo di tutti i permessi possibili vive in `app/Support/PermissionCatalog.php`
(un modulo → azioni possibili: view/create/edit/delete). Un'"azione" (in `admin/roles`)
è semplicemente un nome a cui assegni un sottoinsieme di questi permessi, poi assegni
l'azione a uno o più utenti.

---

## 5. Il bot Audit Centralizzato (Python)

Cartella: `audit-centralizzato/`. Fa due cose, entrambe **attivabili/disattivabili per
singolo cliente** dalla sua scheda nel gestionale (sezione "Audit Centralizzato"):

1. **Zabbix** - legge dallo Zabbix del cliente lo stato dei PC/apparati monitorati
   (uptime, problemi attivi) per ogni sua sede. Per gli apparati SNMP legge anche la
   **versione firmware installata** quando il template espone un item che contiene
   `firmware` nel nome/chiave. Se esiste anche un item `latest`, `available`, `target` o
   `expected`, oppure la macro host Zabbix `{$FIRMWARE.LATEST}` (in alternativa
   `{$FIRMWARE.TARGET}`), confronta le due versioni e indica **Aggiornato** oppure **Da aggiornare**;
   in alternativa usa un problema Zabbix esplicito sull'aggiornamento firmware. Senza
   una versione attesa o un feed del produttore mostra **Verifica non configurata**:
   Zabbix può raccogliere il firmware via SNMP/API, ma non può conoscere da solo l'ultima
   release pubblicata da ogni produttore. Se il PC ha già un agente Zabbix che
   raccoglie il registro eventi di Windows, il report include anche una tabella a parte
   **"Accensioni e spegnimenti"**: PC, tipo di evento (Accensione, Spegnimento pulito,
   Spegnimento anomalo, Sospensione, Ripristino da sospensione) e orario esatto - legge
   solo la cronologia che l'agente sta già raccogliendo, non serve installare né
   configurare nulla di nuovo su Zabbix. Se un PC non ha l'agente configurato per quel
   log, semplicemente non compare in questa tabella (il resto del report non ne risente).
   Dagli item Zabbix `eventlog[...]` può inoltre includere warning, errori ed eventi
   critici dei registri Windows **System** e **Application**, con PC, ID evento,
   sorgente, orario e messaggio sintetico. Il registro **Security** resta escluso per
   impostazione predefinita perché può contenere dati sensibili.

   Per abilitare subito il confronto firmware su un apparato: in Zabbix apri
   **Data collection → Hosts → nome apparato → Macros**, aggiungi
   `{$FIRMWARE.LATEST}` e inserisci come valore la versione approvata. Dopo la successiva
   rigenerazione del report, il gestionale la confronterà con la versione installata.
2. **OSINT** - controlli passivi esterni sui domini/IP del cliente: certificati SSL in
   scadenza, DNS/SPF/DKIM/DMARC, presenza in blocklist (DNSBL).

Alla fine carica i risultati nel gestionale. Non è lui a creare o spedire il documento
definitivo: Laravel unisce Audit, macchine e attività Windows in **un solo report HTML
modificabile**, che viene preparato, approvato e inviato senza generare PDF sul server.

### 💤 Due segnali di inattività diversi, non uno che sostituisce l'altro

Il gestionale conosce l'inattività di un PC da **due fonti indipendenti**, con scopi
diversi - non è che una abbia sostituito l'altra, si completano:

- **Il nostro bot (sempre attivo, nessuna configurazione)**: legge dal registro
  Security locale (`windows_activity.ps1`) quando una sessione finisce per blocco
  schermo/sospensione/logout, e ne usa gli orari per la STIMA di inattività di
  "Presenze per utente" - il tempo tra un accesso e l'altro non coperto da nessuna
  sessione attiva. Copre anche il blocco schermo automatico della policy NIS2
  (`LockAfterSeconds`, vedi sezione dedicata) senza doverlo distinguere da un logout
  normale: è sempre attivo, su ogni cliente, dal primo giorno.
- **Zabbix (opzionale, per cliente, richiede il setup sotto)**: legge da
  `get-idle-seconds.ps1` (`GetLastInputInfo`, secondi da quando mouse/tastiera sono
  fermi) il dato REALE, non stimato dagli eventi di sessione. Dove configurato,
  sostituisce la stima del bot in "Presenze per utente" (più precisa); dove manca,
  resta la stima del bot, segnalata in chiaro con "(stimata)" nel report.

### Attivare il dato reale di Zabbix (opzionale, per cliente)

Configurato per la prima volta il 9 settembre 2026 su De Prova, a livello di
**template** condiviso (non PC per PC - si applica da solo a tutti gli host che lo
usano):

1. **UserParameter sull'agente**: già distribuito via GPO insieme a
   `get-idle-seconds.ps1` (stesso meccanismo/GPO di `restart-zabbix-agent.ps1` -
   vedi "Zeniith - Monitoraggio Workstation"), file
   `zabbix_agent2.d\zeniith-idle.conf`:
   `UserParameter=zeniith.idle.seconds,powershell -NoProfile -ExecutionPolicy Bypass -File "C:\ProgramData\ZeniithTools\get-idle-seconds.ps1"`
2. **Item sul template Zabbix** (`Data collection → Templates → <template PC
   Windows> → Items → Create item`): Key `zeniith.idle.seconds`, Tipo **"Agente
   Zabbix (attivo)"** (non passivo - segue lo stesso tipo degli altri item del
   template, gli agenti sono già configurati per i controlli attivi), Tipo di
   informazione "Numeric (unsigned)", intervallo **1m** (più lento perde precisione
   sui 5 minuti di soglia).
3. **Trigger sullo stesso template** (`Triggers → Create trigger`): usare il
   "Costruttore di espressioni" e scegliere l'item appena creato (scrivere
   l'espressione a mano su un trigger di template richiede il nome esatto del
   template, es. `last(/Windows by Zabbix agent active/zeniith.idle.seconds)>=300` -
   più sicuro lasciar fare al costruttore), **descrizione esattamente `Inattività
   prolungata`** - il gestionale cerca questo testo letterale
   (`ZabbixApiService::findIdleIntervalsForGroup()`), un nome diverso non viene
   trovato.

Nessuna configurazione lato Laravel: basta che il trigger esista con quel nome
esatto sul gruppo host Zabbix già collegato alla sede del cliente. Verifica rapida:
**Monitoring → Latest data**, cerca `zeniith.idle.seconds` - un numero che cambia nel
tempo conferma che il PC lo sta mandando davvero.

### 🚀 Attivazione rapida

Sulla VM con accesso allo Zabbix vero (può essere la stessa del gestionale):
```bash
cd audit-centralizzato
python3 -m venv venv
source venv/bin/activate
pip install -r requirements.txt
cp .env.example .env
nano .env
```
Nel `.env` del bot compila almeno `LARAVEL_API_URL` (`http://<indirizzo-gestionale>/api`)
e `LARAVEL_API_TOKEN` (**deve essere identico** a `AUDIT_INGEST_TOKEN` nel `.env` del
gestionale). L'email del report finale viene inviata da Laravel, non dal bot.
```bash
cp config/clients.example.yaml config/clients.yaml
```
Nel `clients.yaml`, per ogni cliente basta `laravel_client_id` (l'id del cliente nel
gestionale) - il resto lo decide il gestionale stesso.

**Nel gestionale**, sulla scheda di ogni cliente: attiva "Diagnostica di rete" e/o
"Verifica OSINT", "Invio report via email" con l'indirizzo giusto, e - se non vuoi
rivedere ogni report a mano prima che parta - "Invio automatico" con le sezioni da
includere.

Per raccogliere una volta (carica una bozza sul gestionale, non invia nulla):
```bash
python -m src.main
```
Per farlo girare automaticamente (esempio: raccolta ogni lunedì alle 7):
```bash
0 7 * * 1 cd /path/audit-centralizzato && venv/bin/python -m src.main
```

L'invio dei report approvati è gestito dal container `scheduler` di Laravel con
`monitoring-reports:send-scheduled`; non aggiungere un secondo cron Python per l'invio.

### Chi decide cosa fare per ogni cliente

Il bot, ad ogni esecuzione, chiama l'endpoint del gestionale
`GET /api/audit/customers-settings` (autenticato con `AUDIT_INGEST_TOKEN`) e riceve, per
ogni cliente con almeno un modulo attivo: se eseguire Zabbix/OSINT, i parametri Zabbix
di ogni sua sede, e i destinatari email. **La scheda cliente su Laravel decide sempre**,
non il file locale del bot - quest'ultimo (`config/clients.yaml`) è solo un fallback per
i clienti non ancora collegati al gestionale, o se il gestionale è irraggiungibile.

### Installazione (su una VM Debian, o qualunque macchina Linux/Windows con Python)

```bash
cd audit-centralizzato
python3 -m venv venv
source venv/bin/activate          # su Windows: venv\Scripts\activate
pip install -r requirements.txt
```

```bash
cp .env.example .env
```

Nel `.env` del bot, compila:

- `ZABBIX_URL` / `ZABBIX_API_TOKEN` - solo se vuoi anche un fallback locale; in
  produzione normale i parametri Zabbix arrivano dal gestionale, sede per sede.
- SMTP del bot è legacy e non serve nel flusso unificato; configura invece `MAIL_*` nel
  `.env` del gestionale Laravel.
- `LARAVEL_API_URL` (es. `https://gestionale.tuodominio.it/api`) e
  `LARAVEL_API_TOKEN` - **deve essere identico** a `AUDIT_INGEST_TOKEN` nel `.env` di
  Laravel.

```bash
cp config/clients.example.yaml config/clients.yaml
```

Nel `clients.yaml`, per ogni cliente serve solo `laravel_client_id` (l'id del cliente
nella tabella `customers` di Laravel) - il resto (domini, IP, gruppo host Zabbix,
destinatari) è fallback, usato solo se quel cliente **non** è collegato a Laravel.

Poi, nel gestionale, sulla scheda di ogni cliente: attiva "Diagnostica di rete" e/o
"Verifica OSINT", e - sotto - attiva "Invio report via email" scegliendo se mandare
all'email principale del cliente o a una alternativa.

### Revisione prima dell'invio (o invio automatico)

**Il bot non invia l'email al cliente.** Ogni rilevazione alimenta il report mensile unico
del cliente. Il team può modificarlo nell'editor, quindi lo porta separatamente negli
stati **Bozza → Preparato → Approvato → Inviato**. Il gestionale compone e spedisce
esclusivamente l'HTML definitivo. Finché la bozza non è stata modificata a mano, una nuova
rilevazione sostituisce la precedente fotografia automatica invece di accodarla: PC e
apparati non vengono duplicati. Nel documento destinato al cliente compare soltanto il
**periodo di riferimento**, non la data o l'ora in cui il file è stato generato.

Chi ha il permesso di approvare può autorizzare, sul singolo report già approvato, l'invio
automatico HTML in un giorno del mese (1-28). Una modifica
successiva annulla l'autorizzazione e riporta il report in bozza.

Il pulsante **Anteprima e stampa** apre il documento HTML formale. In fondo è disponibile
**Stampa / Salva come PDF**: il PDF non viene generato da Laravel, ma dal browser del PC.
Nella finestra di stampa scegliere la stampante **Salva come PDF** e attivare **Grafica di
sfondo** per conservare intestazioni, celle di stato, grafici e colori. Disattivare
**Intestazioni e piè di pagina** per eliminare data, titolo e indirizzo locale aggiunti
automaticamente da Chrome; questa opzione del browser controlla insieme anche la sua
numerazione delle pagine. La fascia blu ufficiale occupa tutta la larghezza della prima
pagina, mentre il contenuto mantiene margini leggibili. Il documento mostra
solo il periodo di riferimento e usa esclusivamente titoli formali. Il blocco iniziale
con totale PC, OK, Medio, Critico e N/D resta presente sotto il semplice titolo
**Riepilogo**.

### Uso manuale

```bash
python -m src.main --dry-run        # verifica la configurazione, nessuna chiamata di rete
python -m src.main                  # raccoglie i dati, carica una bozza sul gestionale (non invia nulla)
python -m src.main --only-client "Nome Cliente"
```

### ⏱️ Con che frequenza gira? Mensile? Un giorno preciso?

**Il bot non ha nessuna schedulazione propria** - è uno script che fa un giro e finisce
(`python -m src.main`). La frequenza (giornaliera, settimanale, mensile, un giorno
preciso del mese...) la decidi **tu**, con `cron` sulla macchina dove gira:

```bash
crontab -e
```

Esempi:

Serve una sola riga cron per raccogliere i dati. L'invio è già eseguito dal container
`scheduler` del gestionale:

```cron
# Raccolta - esempio settimanale (quello proposto di default nel README del bot)
0 7 * * 1 cd /opt/audit-centralizzato && venv/bin/python -m src.main >> /var/log/audit-centralizzato.log 2>&1

```

La riga di raccolta può essere mensile o giornaliera invece che settimanale. Il comando
Laravel `monitoring-reports:send-scheduled` controlla ogni cinque minuti soltanto i report
approvati e autorizzati.

Su Windows, l'equivalente per il solo bot Audit è un'attività con
`venv\Scripts\python.exe -m src.main`; non va creata un'attività separata per l'invio.

Ogni rilevazione viene comunque registrata nel report mensile del cliente (tab "Audit &
Sicurezza" della scheda cliente), qualunque sia la frequenza scelta - stato "Bozza" finché
qualcuno non lo prepara e approva da lì (vedi sezione 8).

Con questo schema il bot gestisce da solo il fatto che i mesi non hanno tutti la stessa
lunghezza: la tabella "Accensioni e spegnimenti" copre automaticamente 28, 29 (anno
bisestile), 30 o 31 giorni - calcolato ogni volta dal calendario reale, nessun numero
fisso da impostare. Anche il nome del file segue lo stesso principio: ogni esecuzione
durante il mese riscrive lo stesso `report_<cliente>_<mese>_<anno>.html` (es.
`report_cliente_esempio_srl_agosto_2026.html`, sempre aggiornato all'ultimo controllo),
e l'esecuzione del giorno 1 lo "chiude" col nome del mese appena concluso, prima che il
mese nuovo inizi a scrivere sopra un file nuovo.

Un avvertimento che resta valido: il report mostra comunque i problemi Zabbix **ancora
attivi nel momento in cui gira**, non uno storico di tutto quello che è successo (e magari
già stato risolto da solo) durante il mese - solo la tabella "Accensioni e spegnimenti"
copre davvero l'intero periodo.

---

## 6. Sincronizzazione Danea → SQL

File: `Esporta per python/danea_sync_daemon.py` (gira sul PC Windows dove è installato
Danea Easyfatt).

### 🚀 Attivazione rapida

Sul PC Windows dove gira Danea Easyfatt (non sulla VM del gestionale), da PowerShell:

```powershell
cd "Esporta per python"
py -m pip install fdb requests
```

Imposta le variabili d'ambiente nella sessione PowerShell. Password e token non vanno
scritti nel file Python:

| Variabile | Valore |
|---|---|
| `DANEA_DB_PATH` | percorso del database `.eft/.etf` aperto dal servizio Easyfatt |
| `DANEA_DB_PASSWORD` | password Firebird usata dalla connessione DBeaver |
| `DANEA_DB_HOST` | `localhost` |
| `DANEA_DB_PORT` | `31976` per l'istanza Easyfatt verificata |
| `LARAVEL_API_URL` | `http://<indirizzo-gestionale>/api/danea/sync` |
| `DANEA_SYNC_TOKEN` | **deve essere identico** a `DANEA_SYNC_TOKEN` nel `.env` del gestionale |

Prima esegui il controllo in sola lettura, senza inviare dati:

```powershell
py .\danea_sync_daemon.py --dry-run
```

Sul database controllato il 31/08/2026 il risultato atteso è: **344 importabili**, di
cui **169 ZENIITH** e **175 con Extra1 vuoto**, più **147 esclusi con Extra1=NO**. Se i
conteggi coincidono, il primo invio reale si esegue con:

```powershell
py .\danea_sync_daemon.py --once
```

### Come funziona

1. Apre il database tramite il servizio Firebird Easyfatt su `localhost:31976` e avvia
   una transazione **READ ONLY**.
2. Legge i clienti da `"TAnagrafica"`, le sedi da `"TAnagraficaDest"` e i contatti
   aggiuntivi da `"TAnagraficaContatti"`. Di tutte e tre le tabelle conserva ogni colonna
   presente nel database Danea.
3. Le destinazioni vengono collegate tramite `IDAnagr` e `CodDest`. Il flag
   `SedeLegale` identifica la sede legale; `SedeAmmin`, `DestMerce` e tutti gli altri
   campi restano disponibili nei dati completi. Se non esiste una destinazione legale,
   viene usato come fallback l'indirizzo principale di `TAnagrafica`. Le altre sedi
   sono classificate come operative.
4. I record di `TAnagraficaContatti` vengono collegati con `IDAnagr` e conservano `Contatto`,
   `RifAmmin`, telefoni, email, PEC, note e ogni altra colonna presente.
5. Applica `Extra1` (Libero 1): `ZENIITH` importa con connettività, vuoto importa senza
   connettività, `NO` trasmette soltanto il codice da escludere e non l'anagrafica.
6. Invia il lotto a Laravel con Bearer token. Laravel lo valida e lo salva in un'unica
   transazione: un errore annulla tutto il lotto, evitando importazioni parziali.
7. Laravel mantiene separati il proprio `id`, `IDAnagr` e `CodAnagr`. `CodAnagr` è la
   chiave stabile di allineamento ed è salvato come testo per conservare gli zeri
   iniziali. I campi completi sono nella tabella `danea_customer_profiles`, le sedi in
   `customer_sites` e i contatti in `danea_customer_contacts`.
8. Se un cliente già importato diventa `NO`, viene archiviato; profilo e contatti
   Danea vengono rimossi e le sedi sincronizzate vengono rilasciate. Un codice `NO`
   mai importato non crea alcun record cliente.

Il vecchio cliente finto e il controllo della sola dimensione del file sono stati
rimossi. Il demone calcola invece un checksum del contenuto: invia solo quando i dati
cambiano e, se Laravel non risponde, ritenta senza segnare il ciclo come completato.

Il root dispone inoltre di **Sistema → Database Danea**, dove può cercare i profili,
aprire tutte le colonne importate, comprese sedi e contatti, e vedere l'orario
dell'ultimo aggiornamento. Il
pulsante **Aggiorna ora** crea una richiesta sul database centrale; il demone Windows
la rileva al ciclo successivo, forza la rilettura completa e la chiude soltanto dopo
una sincronizzazione riuscita.

### Configurazione (variabili d'ambiente)

| Variabile | Cosa | Default |
|---|---|---|
| `DANEA_DB_PATH` | Percorso del database Danea | obbligatorio |
| `DANEA_DB_PASSWORD` | Password Firebird | obbligatorio |
| `DANEA_DB_HOST` | Host Firebird | `localhost` |
| `DANEA_DB_PORT` | Porta Firebird Easyfatt | `31976` |
| `DANEA_DB_USER` | Utente Firebird | `SYSDBA` |
| `DANEA_DB_CHARSET` | Charset richiesto al server | `UTF8` |
| `FIREBIRD_CLIENT_LIBRARY` | Percorso opzionale di `fbclient.dll` | ricerca automatica |
| `LARAVEL_API_URL` | Endpoint di sync sul gestionale | obbligatorio salvo `--dry-run` |
| `DANEA_SYNC_TOKEN` | Token bearer - **deve combaciare** con `DANEA_SYNC_TOKEN` nel `.env` di Laravel | *(vuoto - va impostato)* |
| `POLL_INTERVAL_SEC` | Intervallo del demone | `60` secondi, minimo `15` |
| `HTTP_TIMEOUT_SEC` | Timeout verso Laravel | `30` secondi |

Avvio:

```powershell
py -m pip install fdb requests
py .\danea_sync_daemon.py
```

Resta acceso (loop infinito) finché non lo fermi con Ctrl+C - in produzione andrebbe
avviato come servizio Windows (o con uno strumento tipo NSSM) così riparte da solo se il
PC si riavvia.

---

## 7. Come togliere tutti i dati finti

Il gestionale, appena installato, viene popolato con dati di sviluppo (20 clienti finti
con sedi, ordini di lavoro, apparati in magazzino...) dal `DatabaseSeeder`. Quando sei
pronto per la produzione:

### Opzione A - Svuotare tutto e ripartire da zero (consigliata prima di andare live)

Cancella il database e ricrea solo le tabelle, **senza rilanciare i seeder**:

```bash
php artisan migrate:fresh
```

⚠️ Questo cancella **anche** gli utenti (incluso l'account root "Test User" di sviluppo)
e i permessi. Subito dopo, ricreati un utente root vero:

```bash
php artisan tinker --execute "App\Models\User::create(['name' => 'Il Tuo Nome', 'email' => 'tu@tuodominio.it', 'password' => bcrypt('una-password-vera'), 'role' => 'root']);"
```

I permessi/azioni vanno ricreati dall'interfaccia (`Azioni e permessi`) o rilanciando
solo quel seeder:

```bash
php artisan db:seed --class=PermissionSeeder
```

### Opzione B - Tenere utenti e permessi, cancellare solo i clienti finti

Se vuoi mantenere gli utenti/permessi che hai già configurato e buttare via solo i dati
di esempio (clienti, sedi, ordini di lavoro, apparati installati, report):

```bash
php artisan tinker --execute "
App\Models\Customer::query()->delete();
"
```

Cancellando i clienti si cancellano **automaticamente a cascata** (per come sono fatte
le tabelle nel database) anche: le loro sedi, ordini di lavoro, credenziali IP/PPPoE,
apparati assegnati e report di audit. Non serve cancellarli uno per uno.

Se vuoi svuotare **anche il magazzino apparati** (i router/ONT/antenne finti generati
dal seeder, indipendenti dai clienti):

```bash
php artisan tinker --execute "
App\Models\AssetAssignment::query()->delete();
App\Models\Asset::query()->delete();
App\Models\AssetProfile::query()->delete();
"
```

Questo **non tocca** utenti, ruoli/permessi, né le impostazioni FreeRADIUS che hai
eventualmente già configurato in "Integrazioni".

### Cosa NON è mai "finto" e va gestito a parte

- **Utenti** - non generati a caso ogni volta: solo `test@example.com` /
  `tecnico@example.com` sono demo (creati dal `DatabaseSeeder`); qualunque altro utente
  che hai creato tu resta lì finché non lo elimini da "Gestione utenti".
- **`config/clients.yaml`** del bot Audit e il file `.env` dei due script Python - sono
  file di configurazione locale, non dati nel database: vanno personalizzati a mano
  (vedi sezioni 5 e 6), non c'è un comando che li "pulisce".

---

## 8. Novità: alert, revisione Audit, agente Windows

Riepilogo di quello che è cambiato di recente, per chi legge questa guida senza aver
seguito ogni singolo commit.

### Alert in tempo reale nel gestionale

La campanella in alto a destra (prima decorativa) ora è collegata davvero. Arriva un
alert quando:

- un agente installato su una macchina cliente invia un report con severity
  `critical`/`warning`;
- il bot Audit trova almeno un problema Zabbix attivo su un cliente;
- una macchina passa a "bloccata" (licenza/token non più validi) o "offline" (nessun
  contatto da più di 20 minuti - controllo automatico ogni 15 minuti).

Riceve l'alert chiunque abbia già il permesso per vedere quel dato nel gestionale
(`clients.view` per le macchine, `audit.view` per Zabbix), più sempre i root - nessun
elenco di destinatari separato da tenere sincronizzato a mano.

### Revisione/approvazione dei report Audit prima dell'invio

Il cambiamento più grande: **il bot Python non invia più l'email al cliente da solo**.
Le sue rilevazioni e quelle dell'agente Windows confluiscono nel report mensile unico,
modificabile e approvabile dal team. L'invio manuale o pianificato parte da Laravel.

Per chi non vuole approvare ogni mese a mano, chi ha il permesso di approvare può, sul
singolo report già approvato, autorizzare l'**invio automatico HTML** in un giorno scelto del
mese (1-28) - lo controlla ogni cinque minuti il
comando Laravel `monitoring-reports:send-scheduled` (vedi sezione 5), nessun cron esterno
da aggiungere. Una modifica successiva al report annulla l'autorizzazione e lo riporta in
bozza, per non spedire mai un contenuto non più rivisto da nessuno.

### Agente Windows: niente più finestra nera, un solo file da installare

Bug reale corretto: l'agente lanciava PowerShell internamente ad ogni ciclo di
monitoraggio senza sopprimere la finestra - risolto (`CREATE_NO_WINDOW`).

L'installazione non richiede più PowerShell/terminale: **`ZeniithAgentInstaller.exe`**
(prodotto da `build-agent.ps1` insieme all'agente vero e proprio) è un unico file da
copiare sul PC del cliente. Doppio click, mostra l'hostname del PC (per essere sicuri di
registrare la macchina giusta), due campi da compilare (indirizzo gestionale, token) e un
bottone "Installa" - nessun secondo file, nessuna finestra del prompt. `install-agent.ps1`
da riga di comando resta solo per chi deve installare su molte macchine in automatico.

---

## 9. Restyling dell'interfaccia

**Stato: 4 pezzi su 5 fatti** - punti 1, 2, 4 e il pezzo "CRM" sotto sono già in
produzione (vedi le note "✅ Fatto" su ognuno). Resta da fare solo il punto 3 (flussi
guidati/wizard), che richiede altre decisioni di prodotto prima di partire.

### Il problema

L'interfaccia attuale (menu laterale, tab dentro la scheda cliente) funziona ma è
cresciuta un pezzo alla volta: oggi la barra laterale ha 6 voci principali più 6 sezioni
"Impostazioni/Infrastruttura/Documenti/Integrazioni/Sistema" collassabili, molte delle
quali contengono solo voci disabilitate ("Documenti", quasi tutta
"Infrastruttura Zeniith", metà di "Integrazioni") - vetrine di funzioni non ancora
costruite, mescolate a quelle vere. Chi deve solo "aprire la scheda di un cliente e
compilare un rapporto di intervento" si trova davanti un menu con 15+ voci, la maggior
parte delle quali non lo riguardano mai. Il risultato: tanti pezzi tecnicamente corretti,
ma nessun percorso guidato che dica "per fare X, vai qui, poi qui".

Il font e lo stile visivo (colori, spaziatura, la libreria di componenti già in
`resources/views/components/`) restano validi e piacciono - il problema è
l'**organizzazione**, non l'estetica dei singoli pezzi.

### Direzione proposta

1. **Menu per ruolo, non per funzionalità.** ✅ Fatto. Le voci `disabled` (stub, nessuna
   funzionalità vera dietro: "Documenti", quasi tutta "Infrastruttura Zeniith")
   e le sezioni rimaste senza nulla dentro (es. "Catalogo clienti", vuota da sempre) ora
   si vedono solo da root - un Tecnico/PM passa da un menu con 10 voci (metà grigie) a
   sole 4 voci reali. Root le vede ancora tutte, come promemoria di cosa manca.
2. **Una home page diversa per ruolo.** ✅ Fatto. Root vede la dashboard d'insieme
   (clienti attivi, sedi in provisioning, ordini aperti in generale, tutti dati reali -
   prima erano numeri finti). Chiunque altro vede subito "I tuoi interventi" (i propri
   ordini di lavoro aperti, i più urgenti/scaduti in evidenza) più un accesso rapido alle
   sezioni per cui ha davvero il permesso. Limite noto: `WorkOrder.technician_name` è
   testo libero, non un vero collegamento all'utente (nessun `technician_id`) - "i tuoi
   interventi" funziona per confronto col nome dell'account, con un avviso esplicito
   quando non trova corrispondenze invece di sembrare vuoto per errore.
3. **Flussi guidati per le operazioni composte.** Non ancora fatto. "Registrare un nuovo
   cliente" resta 4-5 pagine separate (cliente → sede → agente → Audit), nessuna che
   indichi "il prossimo passo è questo". Richiede decisioni di prodotto (quali step ha
   esattamente il wizard?) prima di poter partire.
4. **Meno tab nella scheda cliente, non di più.** ✅ Fatto, con un adattamento: da 6 tab a
   3 - "Anagrafica & sedi" (Sedi e servizi + Credenziali PPPoE/IP), "Assistenza" (Ordini
   di lavoro + Agenti + Apparati installati), "Audit & Sicurezza" (invariata). Non
   unita a "Fatturazione (Danea)" come ipotizzato all'inizio: Danea non ha contenuto
   nella scheda cliente, vive come pagina a sé (`/danea`) - unirla lì avrebbe significato
   spostare una funzionalità, non solo riorganizzare la vista.
   Oggi la scheda si apre su "Panoramica" (cronologia, note e attività da fare, con dati e
   sedi a lato); le altre due aree sono "Sedi e connettività" e "Assistenza e apparati".
   Contatori ed eventi arrivano dalle `CustomerRecordSource` di core e plugin
   (`app/Support/CustomerRecord`).

### Il pezzo "CRM": gestione team con anteprima di cosa vede ogni persona

✅ Fatto. Prima creare un nuovo utente (`Gestione utenti`, solo root) e dargli un'"azione"
erano due passaggi separati: la persona doveva registrarsi da sola su `/register`, POI un
root le assegnava un'azione da un'altra pagina - e in nessun momento era chiaro, mentre si
spuntavano i permessi, cosa quella persona avrebbe visto davvero.

Ora un solo flusso **"Aggiungi persona al team"** (bottone nella pagina "Gestione utenti"):
nome, email, root/azioni - nella STESSA schermata, con un'**anteprima live** accanto
(`<x-permission-picker>`) che ad ogni spunta ricalcola e mostra "Questa persona vedrà: ●
Clienti · ● Ordini di lavoro · Fatturazione (Danea) ..." senza ricaricare la pagina,
riusando `PermissionCatalog::modules()` già esistente. Root non deve più inventarsi/
comunicare una password: l'account nasce con una password casuale inutilizzabile (nemmeno
root la conosce, stesso principio dei token macchina), e la persona invitata riceve
un'email con un link valido 7 giorni per sceglierne una propria e attivare l'account
(`AcceptInviteController`, tabella `users` con `invite_token_hash`). Un invito scaduto o
mai arrivato si rimanda con un click ("Rinvia") senza dover ricreare l'utente.

### Come procedere

Resta solo il punto 3 (flussi guidati/wizard per le operazioni composte) - richiede
decisioni di prodotto (quali step ha esattamente il wizard di creazione cliente? si ferma
alla sede o arriva fino ad Audit/agente?) da prendere insieme prima di partire.

---

## 10. Permessi più granulari per gli ordini di lavoro

✅ Fatto (vedi anche sezione 11 per il resto della ristrutturazione Ordini di lavoro).
Emerso parlando di "azioni" (ruoli) per i tecnici/PM: i permessi di prima su "Ordini di
lavoro" erano troppo grezzi per dire davvero chi può fare cosa.

### Il problema

Oggi il modulo "Ordini di lavoro" ha solo 3 azioni: `view` (vedere), `create` (creare),
`edit` (modificare) - e `edit` in pratica serve a UNA sola cosa: trascinare una card da
una colonna all'altra della board (pianificato → in corso → completato/annullato). Non
esiste alcuna azione per "riassegnare un ordine già esistente" (cambiare tecnico, data,
sede senza doverlo ricreare) - oggi quel campo si può impostare solo in fase di
creazione, mai dopo. E "completare" un intervento (la conferma che il lavoro è davvero
finito) ha lo stesso permesso di un semplice spostamento da "pianificato" a "in corso" -
nessun modo di dire "questa persona può muovere gli interventi ma non chiuderli lei
stessa".

Risultato pratico: un'azione "Project Manager" che deve poter assegnare interventi ai
tecnici, ma MAI segnarli completati lui stesso (la conferma di fine lavoro spetta al
tecnico), oggi non è esprimibile - `work_orders.edit` dà entrambe le cose insieme o
nessuna delle due.

(Da non confondere con `intervention_reports.create`, "Compilare" il rapporto di
intervento vero e proprio: quella è già un'azione separata e già funziona bene per il
caso "il PM assegna ma non compila il rapporto" - il problema descritto qui riguarda
solo il modulo Ordini di lavoro.)

### Direzione decisa

Discusso e deciso: **4 azioni distinte** al posto delle attuali `create`/`edit`:

| Azione | Cosa sblocca |
|---|---|
| `work_orders.view` | Vedere la board e il calendario (invariato) |
| `work_orders.assign` | Creare un nuovo ordine **e** modificare quelli esistenti (tecnico, data, sede, titolo, priorità, descrizione) - la parte "gestionale/coordinamento" |
| `work_orders.move_status` | Spostare un ordine tra pianificato/in corso/annullato (drag&drop) - **non** verso/da completato |
| `work_orders.complete` | Segnare un ordine come completato (o riaprirlo se già completato) - conferma separata, non inclusa in `move_status` |

Con questa divisione, un'azione "PM" può avere `view` + `assign` (crea e riassegna, ma
non tocca mai lo stato), un'azione "Tecnico" può avere `view` + `move_status` +
`complete` (gestisce il proprio lavoro dall'inizio alla fine, ma non può riassegnarsi
interventi da solo) - combinazioni oggi impossibili da esprimere.

### Cosa è stato costruito

1. **`PermissionCatalog`**: `create`/`edit` del modulo `work_orders` sostituiti dalle 4
   azioni sopra.
2. **Nuova funzionalità**: rotta `PATCH /work-orders/{id}` (`WorkOrdersController::update()`)
   + modale "Assegna / Modifica" condiviso da tutte le righe dell'elenco (visibile solo
   con `work_orders.assign`) - prima non esisteva proprio, solo lo stato era modificabile.
3. **`WorkOrdersController::updateStatus()`**: il permesso richiesto dipende dallo stato
   di destinazione (e di partenza) della richiesta - se lo spostamento tocca "completato"
   (in entrata o in uscita) serve `work_orders.complete`, altrimenti
   `work_orders.move_status`. Nessun middleware `permission:...` fisso su quella rotta.
4. **`technician_id`/`assigned_by_id`** aggiunti a `work_orders` (migration
   `add_assignment_fields_to_work_orders_table`): un collegamento vero a un account,
   non più solo `technician_name` in testo libero - la base sia della visibilità a
   cascata sia della home per ruolo del Tecnico (sezione 9), che ora fa un JOIN invece
   di confrontare stringhe.
5. **Migrazione dei ruoli esistenti**: nessuna mappatura automatica, come deciso - chi
   aveva un'azione con `work_orders.create`/`edit` la ritrova "orfana" (permesso non più
   nel catalogo) e va risistemata a mano da "Azioni e permessi". La demo "Tecnico" in
   `DatabaseSeeder` è stata aggiornata a `move_status` + `complete`.
6. Test aggiornati/aggiunti in `WorkOrdersControllerTest`, `PermissionGatingTest`,
   `Admin/RolesControllerTest` (22 test solo per questo controller, inclusa la
   visibilità a cascata - vedi sezione 11).

---

## 11. Ristrutturazione CRM: mappa, ordini di lavoro, calendario

Richiesta arrivata come proposta di ottimizzazione su 4 punti. Stato: **3 fatti, 1
rimandato** (non era obbligatorio).

### 1. Colori sulla mappa - ✅ già a posto, nessuna modifica necessaria

Verificato `resources/views/customers/map.blade.php`: ogni sede è già colorata in base a
`customer_id` con rotazione ad angolo aureo (`hue = (customer_id * 137.508) % 360`) -
tutte le sedi dello stesso cliente hanno sempre lo stesso colore (stessa chiave), e
l'angolo aureo garantisce colori ben distinti anche con centinaia di clienti (nessuna
libreria/palette a elenco fisso da esaurire). I marker sono già raggruppati con
Leaflet.markercluster per reggere il numero di pallini a schermo. Nessun intervento
necessario per arrivare a ~500 clienti.

### 2. Ordini di lavoro in stile CRM - ✅ fatto

La vecchia board Kanban + calendario sulla stessa pagina è stata sostituita da un
**elenco** (`resources/views/work-orders/index.blade.php`): una card per ordine con
cliente/sede, **servizi collegati alla sede** (badge, da `CustomerSite::assignments` -
già esistenti, nessuna nuova tabella), tecnico assegnato, data, stato, e pulsanti
espliciti invece del drag&drop:

- **"Assegna / Modifica"** (solo `work_orders.assign`): un unico modale condiviso da
  tutte le righe (non uno per riga - con molti ordini sarebbe HTML sprecato), popolato
  via Alpine da una mappa `workOrdersById` passata una volta sola.
- **"Segna in corso" / "Rimetti in pianificazione" / "Annulla"** (`work_orders.move_status`)
  e **"Segna completato" / "Riapri"** (`work_orders.complete`) - due permessi diversi,
  vedi sezione 10.
- **"Compila rapporto"** (`intervention_reports.create`, invariato).

Ricerca (titolo/cliente/sede/tecnico) e filtro per stato sono lato client (Alpine),
istantanei, senza ricaricare la pagina.

**Visibilità a cascata, in stile Discord** (`WorkOrdersController::visibleWorkOrders()`):
root vede sempre tutto. Chiunque altro vede il proprio lavoro (ciò che ha assegnato lui
stesso o ciò che gli è stato assegnato come tecnico) **più quello di chiunque abbia
un'azione con un rango più basso della propria**. Il rango è l'ordine delle azioni nella
pagina "Azioni e permessi" (`roles.position`, nuova colonna) - **si configura da solo,
trascinando le azioni per riordinarle**, senza toccare codice e senza dover collegare
persone una per una: basta decidere una volta "Coordinatore" sta sopra "Tecnico", e da
quel momento chiunque abbia l'azione Coordinatore vede il lavoro di chiunque abbia
l'azione Tecnico, automaticamente, anche per le persone aggiunte al team più avanti.
Due azioni con lo stesso rango non si vedono a vicenda. Chi ha `work_orders.assign`
(coordinatore/PM) vede anche il "pool" di ordini non ancora assegnati da nessuno
(compresi tutti quelli creati prima di questa funzionalità).

**Vedere e agire sono due cose separate.** `work_orders.view` da solo mostra comunque i
propri interventi assegnati (in sola lettura: nessun pulsante, nessuna azione) - non
serve avere anche `assign`/`move_status`/`complete` solo per poterli vedere. Questi tre
permessi restano necessari solo per i PULSANTI (Assegna/Modifica, Segna in corso,
Segna completato...), non per la visibilità in sé. Esempio a 3 livelli, verificato con un
test dedicato (`test_a_three_tier_hierarchy_works_as_expected`):
- **Tecnico Junior** (solo `view`): vede i propri interventi, nessun pulsante.
- **Tecnico Senior** (`view` + `complete`, rango più alto): vede anche il lavoro del
  junior, e può segnarlo completato.
- **Coordinatore** (`view` + `assign` + `move_status` + `complete`, rango più alto di
  entrambi): vede tutto, ha tutti i pulsanti.

**Attenzione a reparti diversi con la stessa gerarchia.** Il rango è un unico elenco
globale, non un albero per reparto: se un'azione puramente amministrativa (senza alcun
permesso `work_orders.*`) viene messa più in alto di "Tecnico", **non vede comunque
nulla** (il filtro parte sempre da "hai un permesso legato agli ordini di lavoro?", il
rango conta solo dopo). Il rischio esiste solo se a un'azione non tecnica viene dato
anche un permesso `work_orders.assign`/`move_status`/`complete` per un altro motivo (es.
gestisce anche un po' di logistica) - in quel caso, se piazzata sopra "Tecnico",
vedrebbe anche il lavoro dei tecnici pur essendo un reparto diverso. Non esiste (ancora)
un concetto di "reparti" con gerarchie indipendenti tra loro - se serve, è una modifica a
parte da valutare.

`technician_name` (testo libero) non è stato rimosso: resta come fallback per gli ordini
già esistenti mai assegnati a un account reale (`technician_id`, nuovo, con vincolo di
chiave esterna verso `users`) - vedi `WorkOrder::technicianDisplayName()`. Nessun
backfill automatico tentato: un nome scritto a mano non è mai garantito coincidere con
l'utente giusto.

### 3. Calendario separato - ✅ fatto

Nuova pagina dedicata `GET /work-orders/calendar` (`work-orders.calendar`,
`resources/views/work-orders/calendar.blade.php`) con lo stesso FullCalendar di prima
(mese/settimana/elenco, click su un evento per i dettagli), stessa regola di visibilità
a cascata - semplicemente non più annegato nella pagina dell'elenco. Link "Vedi
calendario" in alto nell'elenco, "Torna all'elenco" nella pagina calendario.

### 4. Chiusura intervento con foto - non ancora fatto (esplicitamente non obbligatorio)

Il form di chiusura intervento (`intervention-reports/create.blade.php`) ha già una
sezione "Dettagli tecnici" a righe libere (etichetta + valore, aggiungibili/rimovibili) e
firme testuali tecnico/cliente - manca solo l'allegato foto. Quando si vuole procedere:
`InterventionReport.details` è già un campo JSON libero, si presta a contenere anche
riferimenti a file caricati; serve solo (a) input file con capture da fotocamera su
mobile, pensato a icone come richiesto, (b) storage lato server (`Storage::disk('local')`,
stesso disco già usato per i PDF dei rapporti) e (c) collegamento nel PDF generato da
DomPDF. Non obbligatorio per completare l'intervento, per scelta esplicita.

---

## 12. Monitoraggio accessi Windows e ore rilevate

### Architettura e flusso dei dati

Per ogni cliente esiste un solo punto di raccolta Windows:

1. le workstation inoltrano alcuni eventi Windows al Server/DC del cliente tramite
   **Windows Event Forwarding (WEF)**;
2. il Server/DC conserva gli eventi nel registro locale `ForwardedEvents`;
3. `ZeniithAgent.exe`, installato soltanto sul Server/DC, legge quel registro insieme ai
   dati AD e invia un pacchetto cifrato al relay/proxy del cliente;
4. il gestionale preleva il pacchetto dal relay, genera alert e aggiorna il report unico;
5. il gestionale compone l'HTML definitivo dopo preparazione e approvazione; un eventuale
   PDF viene creato soltanto con “Stampa / Salva come PDF” nel browser del PC. Il cliente
   non riceve automaticamente dati grezzi.

`report_ok=True` nel log dell'agente significa che il pacchetto è arrivato al relay;
non significa ancora che Laravel lo abbia importato. L'importazione automatica è gestita
dallo scheduler, oppure può essere verificata manualmente con:

```bash
docker compose exec app php artisan relay:pull-reports -vvv
```

Il traffico WEF rimane nella LAN/dominio del cliente. Non occorre installare l'EXE sulle
workstation e non occorre pubblicare il Domain Controller su Internet.

### Eventi raccolti e significato delle ore

Vengono inoltrati soltanto gli eventi necessari:

- accesso locale, accesso RDP, logout e fine sessione (`4624`, `4634`, `4647`);
- accesso fallito (`4625`);
- blocco e sblocco schermo (`4800`, `4801`);
- riconnessione/disconnessione RDP (`4778`, `4779`);
- sospensione, ripresa, avvio e spegnimento (`42`, `1`, `6005`, `6006`, `6008`).

Del `4624` vengono considerati solo i tipi interattivi `2`, `7`, `10`, `11`, `12` e
`13`. Il tipo `3` (SMB, servizi e accessi di rete) viene escluso perché non rappresenta
una persona davanti al PC. Account macchina e account di servizio vengono esclusi.

Il report mostra questi dati tutti nella sezione fissa **"Presenze per PC"** (spiegata
subito sotto): totale per utente/PC, dettaglio giornaliero quando il pacchetto lo porta,
ora di inizio e fine delle singole sessioni, sessioni incomplete quando manca un evento
finale (senza inventare un orario), e i periodi di inattività (accessi falliti,
sospensioni, spegnimenti anomali - sia dal bot Windows sia da Zabbix), uniti in ordine
cronologico per PC. Non più anche nel corpo modificabile del report ("Presenze e ore
rilevate dalle sessioni Windows", con una tabella "Totali per utente e PC" separata):
tolta su richiesta esplicita, mostrava lo stesso concetto due volte - spesso entrambe
vuote quando WEF non è ancora configurato, ed era rimasta anche un bug reale dov'era: se
mancava sia `totals` sia `daily_totals` (restavano solo `sessions`/`events`) restava
titolo e paragrafo introduttivo seguiti dal vuoto, sembrava una sezione rotta.

La dicitura corretta è **ore rilevate dalle sessioni Windows**: è una misura tecnica
tra login/sblocco e logout/blocco/sospensione, non una certificazione delle ore di lavoro
ai fini giuslavoristici. Un PC sbloccato non dimostra da solo che la persona stesse
lavorando. Il blocco automatico riduce, ma non elimina, questa differenza.

Nella tabella **Password in scadenza**, tutta la cella “Scadenza” è colorata in base
all'urgenza: rosso per password già scadute o con massimo 7 giorni residui, arancione
da 8 a 14 giorni, giallo da 15 a 30 giorni e verde oltre 30 giorni. I colori restano
visibili anche nell'anteprima HTML e nella stampa con “Grafica di sfondo” attiva.
Subito dopo questa tabella, il titolo **Salute PC (N)** introduce chiaramente
l'elenco dei computer che dispongono di dati sufficienti per la valutazione. Le colonne
**Inattività** e **Media ore** sono state tolte da qui su richiesta esplicita (valgono
per l'intero periodo del report, non sono un dato "di oggi" come le altre colonne) - il
dato resta comunque nella descrizione stato di ogni PC e nella sezione fissa "Presenze
per PC" (vedi sotto), solo non più come colonna dedicata. Al loro posto:
**CPU** (stesse soglie di `rating()`: critico dal 90%, medio dall'80%) e **Ultimo
aggiornamento Windows** (data dell'ultima patch installata, con sotto un'etichetta
Aggiornato/Da verificare/Da aggiornare in base a quanti giorni sono passati - 30/60 -
una stima sull'età della patch nota, non la certezza di un aggiornamento pendente: per
Windows non abbiamo un segnale equivalente al confronto versione-attuale/versione-più-
recente che usiamo per il firmware degli apparati di rete).

La tabella **Salute PC** ha 9 colonne: senza larghezze dedicate, divise in parti uguali,
"Descrizione stato" (l'unico testo lungo) restava stretta e andava a capo su tante
righe - la tabella sembrava "compressa" (segnalato dall'utente, confrontandola con
"Password in scadenza"). Corretto in due modi, senza toccare il testo della
descrizione (rimasto quello di sempre, per richiesta esplicita):

- una classe propria `health-table` con larghezze fisse per le colonne corte (Nome,
  IP/DNS, Stato, Disco libero, RAM, CPU, Ultimo aggiornamento Windows, Problemi attivi),
  lasciando tutto lo spazio libero a "Descrizione stato";
- la cella "Descrizione stato" è troncata su una riga a schermo (`text-overflow:
  ellipsis`) e si espande al passaggio del mouse (`position: absolute` sulla cella
  stessa, non su uno `<span>` aggiunto - `<span>` non è tra i tag ammessi da
  `ReportHtmlSanitizer`, verrebbe tolto al primo salvataggio) senza spostare le righe
  sotto. **In stampa/PDF il testo torna sempre intero** (`@media print` toglie il
  troncamento): il passaggio del mouse non esiste su carta, niente deve sparire dal
  documento stampato.

Anche le colonne **Disco libero, RAM, CPU, Ultimo aggiornamento Windows e Problemi
attivi** della tabella PC, e **Stato/Aggiornamento firmware/Problemi attivi** della
sezione Apparati di rete (spiegata sotto), sono colorate a tutta cella con lo stesso
schema verde/arancione/rosso/grigio del riepilogo in cima (classi
`metric-ok/medium/critical/nd`): verde quando il dato è nella norma, arancione/rosso
quando richiede attenzione (soglie definite in `WindowsHostReportRenderer`, vicino a
`metricCell()`), grigio quando il dato non è disponibile.

**Apparati di rete (sezione fissa, gestionale, mai nel report inviato).** Switch/access
point/firewall/router monitorati da Zabbix, con lo stato che Zabbix sa davvero dare
(raggiungibile o no, aggiornamento firmware) - tolti dal corpo modificabile del report
su richiesta esplicita, stessa idea di "Sicurezza e rete": un dato tecnico utile a chi
gestisce il cliente, non da mandare nel report che il cliente riceve. Salvati in
**`MonitoringReport::network_devices_summary`** (`WindowsHostReportRenderer::
networkDevices()`, dati puri, non HTML - stessa idea di `presenceByPc()`), mostrati dal
partial `monitoring-reports/partials/network-devices.blade.php`, incluso **solo** in
`show.blade.php` (mai in `print.blade.php`).

**Presenze per PC (sezione fissa, fuori dal corpo modificabile).** Con 30 PC su un mese intero, le vecchie tabelle piatte "Sessioni rilevate"/"Accessi
falliti e stato alimentazione PC" (una riga per singola sessione/evento) arrivavano a
oltre 800 righe in tutto - verificato con un cliente demo da 30 postazioni - e stavano
in cima al report, prima di "Salute PC" e dei problemi attivi: il cliente doveva
scorrere pagine di orari di login prima di arrivare a qualcosa di utile.

Sostituite da **`WindowsHostReportRenderer::presenceByPc()`**, che NON produce HTML ma
dati puri (stessa idea di `pc_status_summary`/`activity_summary`): per ogni PC, una
riga compatta (primo/ultimo giorno, ore totali lavorate, media/giorno, qualità - "X/Y
sessioni complete", colorata come le altre celle a colpo d'occhio) più il dettaglio
completo dentro `entries`, ordinato cronologicamente: ogni sessione reale (utente,
inizio, fine, durata, qualità) e ogni periodo di inattività, sia dal bot Windows
(sospensioni/riavvii/spegnimenti rilevati sul PC) sia da Zabbix (PC spento/
irraggiungibile secondo il trigger "agente non disponibile") - due segnali indipendenti
per lo stesso concetto, uniti in un'unica lista invece di restare separati.

Il risultato viene salvato in un nuovo campo fisso, **`MonitoringReport::
presence_summary`** (migrazione dedicata, stesso schema di `pc_status_summary`/
`security_summary`/`activity_summary`), e mostrato dal partial
`monitoring-reports/partials/presence-by-pc.blade.php`, incluso **prima** del corpo
modificabile in `print.blade.php`/`show.blade.php` (su richiesta esplicita: la tabella
resta compatta di suo - una riga per PC, dettaglio dentro una tendina chiusa - quindi
metterla per prima non reintroduce il problema delle centinaia di righe in cima).

**Perché è fuori da `$report->html` e non un'altra tabella modificabile**: il dettaglio
di ogni PC sta dentro un `<details>`/`<summary>` nativo (nessun JavaScript per aprirlo -
funziona anche dentro un client di posta). Un `<details>`/`<summary>` era già stato
provato UNA VOLTA per accorciare le descrizioni lunghe di "Descrizione stato" (vedi il
commento su `WindowsHostReportRenderer::descriptionCell()`) e tolto: Tiptap non ha uno
schema per questo tag e lo appiattisce in testo semplice alla prima modifica del
report, anche non toccando quella sezione specifica. Tenendo "Presenze per PC" fuori
da `$report->html` (come i grafici a torta/istogramma), il tecnico può modificare
liberamente il testo del report senza mai rompere le tendine.

**"Stampa questo PC"**: un pulsante dentro ogni tendina copia SOLO la tabella di
quel PC in un contenitore vuoto (`#single-pc-print-area`, figlio diretto di `<body>`)
e chiama `window.print()` - nessun link, nessun file generato sul server, resta tutto
nello stesso HTML (richiesto esplicitamente). Il CSS nasconde "`body > *`" tranne
quel contenitore durante la stampa (`body.printing-single-pc`).

**Stampare l'intero report** (pulsante "Stampa / Salva come PDF", non "Stampa questo
PC") deve invece mostrare TUTTE le tendine per intero, anche se chiuse a schermo -
altrimenti in PDF resterebbe solo la riga "Vedi il dettaglio completo", senza la
tabella sotto (bug reale, segnalato: sembrava vuoto). Un CSS "`display: block
!important`" sulla tabella figlia **non basta**: Chrome nasconde il contenuto di
`<details>` chiusa con un meccanismo interno che quella regola non riesce a scavalcare
(verificato per davvero: la tabella restava alta 0px anche forzando quella regola).
L'unico modo affidabile è aprire per davvero l'attributo `open` di ogni `<details>`
poco prima di stampare (evento `beforeprint`), e richiuderle esattamente come erano
dopo (`afterprint`) - script identico in `print.blade.php` e in `show.blade.php`.

**Colori delle celle e editor del report** (nota storica - dal 10/9/2026 il Business
Insight non usa più l'Editor Documentale, vedi 14.3, quindi questo meccanismo non è più
esercitato da nessun report reale; resta descritto qui perché `ReportHtmlSanitizer` è
tuttora usato da `WindowsHostReportRenderer` per il contenuto auto-generato, e l'editor
stesso resta nel gestionale per futuri moduli): tutti i colori a tutta cella del report
(quadrato Stato `status-square-1`…`5`, badge di rating `rating-ok/medium/critical/
unknown`, colonna Scadenza `password-expiry-critical/warning/caution/ok`, colonne "a
colpo d'occhio" `metric-ok/medium/critical/nd`) sopravvivevano a un salvataggio manuale
nell'editor solo perché erano su una whitelist doppia, mantenuta manualmente in
**due punti che dovevano restare identici**:

- `app/Support/ReportHtmlSanitizer.php` (costante `SAFE_CLASSES`) - lato Laravel, pulisce
  l'HTML che il browser manda al salvataggio;
- `resources/js/app.js` (costante `SAFE_REPORT_CLASSES`, dentro `createReportEditor`) -
  lato Tiptap, l'editor stesso; senza questa, Tiptap "dimentica" ogni classe non elencata
  già al primo caricamento del report nell'editor, prima ancora di salvare.

Aggiungendo una nuova classe di colore (es. una nuova colonna colorata), va aggiunta
**in entrambi i file**: dimenticare solo `resources/js/app.js` è esattamente il bug che
faceva perdere il colore della colonna Scadenza dopo un salvataggio (la classe era già
ammessa lato Laravel, ma non lato editor).

Se una nuova classe colore in `resources/css/app.css` usa esattamente lo stesso
esadecimale già scritto a mano altrove nel file (es. lo stesso verde di `.rating-ok`),
la build Tailwind/Vite può produrre silenziosamente una regola vuota per quella classe
- spariva dal CSS compilato senza nessun errore in fase di build (successo con
`metric-medium/critical/nd`, `metric-ok` mancante). Usare i token del tema
(`var(--color-success-700)` invece di `#0e5c36`, per esempio) evita il problema ed è
comunque la convenzione già in uso per la palette di stato di questo file.

### 12.1 Preparare il Server/DC come collector

Sul Server/DC scarica `configure-wef-collector.ps1`, apri **PowerShell come
amministratore** ed esegui:

```powershell
cd "$env:USERPROFILE\Downloads"
Set-ExecutionPolicy -Scope Process Bypass -Force
Unblock-File .\configure-wef-collector.ps1
.\configure-wef-collector.ps1

wecutil.exe es
Get-Service Wecsvc,WinRM
```

Il risultato deve contenere la sottoscrizione `Zeniith-Workstation-Activity`; `Wecsvc` e
`WinRM` devono essere `Running`. Lo script è idempotente: se la sottoscrizione esiste
già non la ricrea e non perde i bookmark degli eventi raccolti. Il registro
`ForwardedEvents` viene abilitato con dimensione massima di 1 GB.

### 12.2 Installare l'agente soltanto sul Server/DC

Sul PC di build:

```powershell
cd C:\Users\tuoutente\Desktop\zeniith-isp-panel\audit-centralizzato
.\build-agent.ps1
```

Distribuire soltanto `dist\ZeniithAgentInstaller.exe`. Nell'installer inserire:

- URL del relay/proxy assegnato al cliente, per esempio `http://192.0.2.23:8080`;
- token della macchina copiato dalla sezione **Agenti** del cliente nel gestionale.

L'installer registra l'attività `Zeniith ADMonitor Agent` come `SYSTEM`. Un controllo
leggero gira ogni minuto; la scansione completa parte nel giorno configurato o quando
viene richiesta dal gestionale. Verifica:

```powershell
schtasks.exe /Query /TN "Zeniith ADMonitor Agent" /V /FO LIST
Get-Item "C:\Program Files\ZeniithAgent\ZeniithAgent.exe"
Get-Content "C:\ProgramData\ZeniithAgent\agent.log" -Tail 60
```

Il percorso corretto del log è `C:\ProgramData\ZeniithAgent\agent.log`, senza la
sottocartella `logs`. `Last Result: 0` e `report_ok=True` confermano rispettivamente
l'esecuzione dell'attività e la consegna al relay.

Se si reinstalla una versione aggiornata:

```powershell
schtasks.exe /Change /TN "Zeniith ADMonitor Agent" /DISABLE
schtasks.exe /End /TN "Zeniith ADMonitor Agent"
Stop-Process -Name ZeniithAgent -Force -ErrorAction SilentlyContinue
```

Poi avviare il nuovo installer con lo stesso URL e token. L'installer ricrea e riabilita
l'attività. L'EXE non contiene `wkhtmltopdf` e non genera copie HTML/PDF locali.

### 12.3 Individuare con precisione il collector

Sul DC:

```powershell
$CollectorFqdn = "$env:COMPUTERNAME.$env:USERDNSDOMAIN"
$CollectorFqdn
Resolve-DnsName $CollectorFqdn
```

Usare sempre il nome FQDN restituito, per esempio
`WIN-SERVER01.ESEMPIO.LAN`. Se DNS restituisce più indirizzi perché il server ha più
schede, non cancellare un indirizzo necessario all'infrastruttura: verificare invece che
le workstation riescano a raggiungere il collector sulla rete corretta.

### 12.4 Copiare lo script client in SYSVOL

Scarica `configure-wef-client.ps1` sul DC. Non eseguirlo direttamente sul server con i
valori predefiniti, perché imposterebbe anche blocco e ibernazione. Copialo in SYSVOL:

```powershell
Import-Module ActiveDirectory

$DomainFqdn = (Get-ADDomain).DNSRoot
$Destination = "\\$DomainFqdn\SYSVOL\$DomainFqdn\scripts\configure-wef-client.ps1"

Copy-Item "$env:USERPROFILE\Downloads\configure-wef-client.ps1" $Destination -Force
Get-Item $Destination
```

Se il file non viene trovato, individuarne il percorso reale senza modificare nulla:

```powershell
Get-ChildItem "C:\Users" -Filter "configure-wef-client*.ps1" -File -Recurse `
  -ErrorAction SilentlyContinue | Select-Object FullName
```

### 12.5 Selezionare solo le workstation

Prima di creare la GPO, raggruppa i computer per contenitore:

```powershell
Get-ADComputer -Filter * |
  Group-Object { $_.DistinguishedName -replace '^CN=[^,]+,', '' } |
  Sort-Object Count -Descending |
  Select-Object Count,Name
```

Se i PC sono nel contenitore predefinito `CN=Computers`, la GPO non può essere collegata
direttamente a quel contenitore. Per non spostare oggetti AD e non coinvolgere server,
NAS o Domain Controller, crea un gruppo di sicurezza dedicato:

```powershell
$GroupName = "Zeniith-Monitored-Workstations"
$DomainDN = (Get-ADDomain).DistinguishedName

if (-not (Get-ADGroup -Filter "Name -eq '$GroupName'")) {
    New-ADGroup -Name $GroupName -SamAccountName $GroupName `
      -GroupCategory Security -GroupScope Global -Path "CN=Users,$DomainDN"
}

$Workstations = Get-ADComputer -SearchBase "CN=Computers,$DomainDN" -Filter * `
  -Properties OperatingSystem,Enabled |
  Where-Object {
      $_.Enabled -eq $true -and
      $_.OperatingSystem -match '^Windows (10|11)'
  }

Add-ADGroupMember -Identity $GroupName -Members $Workstations
```

Controllare sempre il gruppo prima di applicare la GPO:

```powershell
$Members = Get-ADGroupMember "Zeniith-Monitored-Workstations" |
  Where-Object ObjectClass -eq "computer" |
  ForEach-Object {
      Get-ADComputer $_.DistinguishedName -Properties OperatingSystem,Enabled
  }

$Members | Sort-Object Name |
  Format-Table Name,OperatingSystem,Enabled -AutoSize

"--- EVENTUALI SERVER O NAS NEL GRUPPO ---"
$Members | Where-Object {
    $_.OperatingSystem -match "Server" -or $_.Name -match "^NAS"
} | Format-Table Name,OperatingSystem,Enabled
```

Sotto l'ultima intestazione non deve comparire nulla. Un computer disabilitato non
applica la GPO finché resta disabilitato. Il gruppo è statico: quando si aggiunge un nuovo
PC al dominio bisogna aggiungerlo anche a `Zeniith-Monitored-Workstations`.

### 12.6 Creare e proteggere la GPO

La GPO viene collegata al dominio ma autorizzata ad applicarsi soltanto al gruppo appena
creato:

```powershell
Import-Module GroupPolicy

$GpoName = "Zeniith - Monitoraggio Workstation"
$DomainDN = (Get-ADDomain).DistinguishedName
$AuthenticatedUsers = (
    New-Object System.Security.Principal.SecurityIdentifier("S-1-5-11")
).Translate([System.Security.Principal.NTAccount]).Value.Split("\")[-1]

$Gpo = Get-GPO -Name $GpoName -ErrorAction SilentlyContinue
if (-not $Gpo) { $Gpo = New-GPO -Name $GpoName }

if (-not ((Get-GPInheritance -Target $DomainDN).GpoLinks |
    Where-Object DisplayName -eq $GpoName)) {
    New-GPLink -Name $GpoName -Target $DomainDN -LinkEnabled Yes
}

Set-GPPermission -Name $GpoName -TargetName $AuthenticatedUsers `
  -TargetType Group -PermissionLevel GpoRead
Set-GPPermission -Name $GpoName -TargetName "Zeniith-Monitored-Workstations" `
  -TargetType Group -PermissionLevel GpoApply
```

`Authenticated Users` mantiene soltanto la lettura; l'applicazione spetta al gruppo
Zeniith. Domain Controller, server e NAS non presenti nel gruppo restano esclusi.

### 12.7 Inserire lo script di avvio nella GPO

Apri `gpmc.msc`, quindi:

1. **Forest/Domini > dominio > Group Policy Objects**;
2. clic destro su **Zeniith - Monitoraggio Workstation > Edit/Modifica**;
3. **Computer Configuration > Policies > Windows Settings > Scripts
   (Startup/Shutdown)**;
4. apri **Startup/Avvio**, scheda **Scripts**, premi **Add/Aggiungi**;
5. in **Script Name** inserisci `powershell.exe`;
6. in **Script Parameters** inserisci, adattando dominio e FQDN:

```text
-NoProfile -ExecutionPolicy Bypass -File "\\esempio.lan\SYSVOL\esempio.lan\scripts\configure-wef-client.ps1" -CollectorFqdn "WIN-SERVER01.ESEMPIO.LAN" -RefreshSeconds 60 -LockAfterSeconds 600 -HibernateAfterMinutes 30
```

Premere **Apply** e **OK**. La configurazione applica alle sole workstation:

- inoltro WEF ogni 60 secondi;
- blocco schermo dopo 300 secondi senza input;
- ibernazione dopo 30 minuti di inattività.

Per non imporre l'ibernazione usare `-HibernateAfterMinutes 0`. Queste sono regole locali
di inattività: un PC già irraggiungibile non può ricevere dal DC un comando remoto di
spegnimento. Il gestionale può segnalarlo, ma non deve indicarlo come spento senza prova.

### 12.8 Applicazione senza interrompere chi lavora

Lo script è configurato come **script di avvio**. Salvare la GPO non riavvia, non spegne
e non interrompe i PC. Non eseguire `gpupdate /boot`, `shutdown` o riavvii forzati durante
l'orario di lavoro.

Lo script partirà al prossimo riavvio naturale di ciascuna workstation. Un semplice
`gpupdate /force` può aggiornare la GPO, ma **non esegue lo script di avvio nella sessione
corrente**. Si può quindi lasciare che i PC entrino progressivamente nel monitoraggio.

WEF non recupera automaticamente tutta la cronologia precedente: gli eventi utili
iniziano ad arrivare dopo l'applicazione della sottoscrizione. Il primo report mensile
completo richiede che la raccolta rimanga attiva per l'intero periodo.

### 12.9 Verifica facoltativa dopo il primo riavvio naturale

I comandi seguenti servono soltanto per diagnosi; non sono obbligatori per il normale
funzionamento.

Sul Server/DC:

```powershell
wecutil.exe gr "Zeniith-Workstation-Activity"

Get-WinEvent -LogName ForwardedEvents -MaxEvents 20 |
  Select-Object TimeCreated,Id,MachineName |
  Format-Table -AutoSize
```

Su una workstation di prova:

```powershell
Get-WinEvent -LogName 'Microsoft-Windows-Forwarding/Operational' -MaxEvents 20 |
  Select-Object TimeCreated,Id,LevelDisplayName,Message
```

Se `ForwardedEvents` è ancora vuoto prima del riavvio dei client, il report deve mostrare
**nessun evento ricevuto**, non `powershell_script_failed`. Le vecchie versioni
dell'agente potevano produrre l'errore
`NoMatchingEventsFoundException` su Windows PowerShell 5.1: installare un agente che
includa il fix `e7374f6` o successivo. I vecchi report in errore rimangono nello storico;
quelli nuovi usano il collector corretto.

---

## 13. Zeniith Agent unificato: raccolta locale, Safety Scanner integrato, auto-registrazione

Cambiamento architetturale del 7-8 settembre 2026, aggiunto sopra il modello descritto
nella sezione 12 (un solo `ZeniithAgent.exe` sul Server/DC, che legge WEF + fa un giro WMI
su tutto il dominio). Quel modello resta valido e continua a funzionare per chi lo usa
già, ma ha un problema reale, emerso in una sessione di debug di ore: il giro WMI/WinRM
del DC verso ogni singolo PC del dominio si rompe facilmente per firewall/permessi/
routing tra sedi diverse, ed è difficile da diagnosticare da remoto.

### Il nuovo modello: un agente per PC, come Zabbix

Invece di un solo agente centrale che chiama in rete tutti i PC, **ogni PC ha il proprio
agente**, che raccoglie **solo se stesso** (CPU/RAM/disco, presenze/sessioni Windows dal
registro eventi *locale*, Safety Scanner) - zero chiamate di rete verso altri PC, zero
dipendenza da WMI/WinRM per raggiungerli. Lo stesso eseguibile (`ZeniithAgent.exe`) sa fare
entrambe le cose: quale script PowerShell lancia (`monitor.ps1`, il vecchio giro su tutto
il dominio, o `monitor-local.ps1`, il nuovo - solo se stesso) si decide all'installazione,
non serve un file diverso.

| | `monitor.ps1` (vecchio, sezione 12) | `monitor-local.ps1` (nuovo) |
|---|---|---|
| Cosa raccoglie | Tutti i PC del dominio via WMI/WinRM | Solo il PC dove gira |
| Presenze/sessioni | Registro `ForwardedEvents` (richiede WEF configurato, sezione 12.1) | Registro `Security` locale, nessun WEF necessario |
| Dove si installa | Solo sul Server/DC | Su ogni PC che si vuole monitorare (DC incluso, se si vuole) |
| Safety Scanner | Distribuito a parte via GPO (versione superata) | **Integrato nello stesso EXE**, estratto ed eseguito da solo |
| Frequenza raccolta/scansione | Fissa nel codice | **Configurabile per cliente** dal gestionale (vedi sotto) |

### Cosa si configura dal gestionale, per cliente

Nella scheda cliente, box "Agente di monitoraggio": ogni cliente ha ora due valori propri
(colonne `data_collection_interval_hours`/`security_scan_interval_hours` su `customers`,
default 3 ore e 24 ore se non impostati) - "il tecnico decide sempre", non un valore
fisso uguale per tutti. Arrivano all'agente tramite la stessa risposta di
`/agent/license-check` che già gli dice se e quando fare la scansione completa
(`Machine::shouldRunFullCheck()`/`requestFullCheck()`, sezione "Manda ora i dati" già
esistente) - stessa strada, sia in modalità diretta sia via proxy relay (vedi
`SyncRelayMachines`/`relay_proxy.py`, che portano questi due campi fino al proxy).

### Auto-registrazione: un token per cliente, non uno a mano per ogni PC

Distribuire lo stesso file su tanti PC (via GPO) pone un problema: da dove prende ognuno
il proprio token, se il token oggi si genera a mano un PC alla volta dalla scheda cliente?
Distribuire lo stesso token-macchina a tutti li farebbe collidere come se fossero un'unica
macchina nel gestionale.

Soluzione: ogni **cliente** ha un solo **token di iscrizione** (box "Token di iscrizione
automatica" nella scheda cliente, sopra "Registra una macchina" - `Customer::
ensureAgentEnrollmentToken()`/`regenerateAgentEnrollmentToken()`, colonna
`agent_enrollment_token`), uguale per tutti i suoi PC. Un PC nuovo, mai visto prima, lo usa
**una sola volta** per chiamare `POST /api/agent/enroll` con il proprio hostname
(`AgentEnrollmentController`): riceve indietro un vero token di macchina
(`Machine::issueApiToken()`), da quel momento è una macchina normale nel gestionale -
stesso revoca/disabilita/rigenera di sempre, nessuna differenza rispetto a una registrata
a mano.

**Il gestionale non è mai raggiungibile pubblicamente da un PC cliente** - ogni cliente
passa sempre dal proprio proxy relay (mai in modalità "diretta", che quindi in pratica non
viene mai usata). L'auto-registrazione doveva quindi funzionare anche lì: il proxy
(`relay_proxy.py`) non conosce i token di iscrizione dei clienti (non è la fonte di
verità), quindi **inoltra** la richiesta al gestionale vero via Tailscale
(`POST /api/relay/agent/enroll` → `RELAY_GESTIONALE_URL` + `/api/agent/enroll`) e ritorna
la risposta così com'è, senza deciderla da solo. La macchina risultante compare nel
database del proxy (`relay_machines`) al prossimo giro di sincronizzazione da Laravel
(`SyncRelayMachines`, ogni 5 minuti) - fino ad allora il PC riceve "non ancora attivo" dal
license-check, e il ciclo leggero dell'agente (ogni minuto) ritenta da solo senza bisogno
di intervenire.

Se il gestionale fa virtual host per nome (nginx/openresty con `server_name`, come in
produzione con `zeniith.panel.local`), raggiungerlo per IP Tailscale nudo rischia di
finire sul vhost sbagliato: `RELAY_GESTIONALE_HOST` nel `.env` del proxy forza l'header
`Host` sulla richiesta inoltrata, indipendentemente da come risolve il DNS sulla rete del
cliente (che non conosce affatto quel nome).

### Attivare l'auto-registrazione (checklist di deploy)

**1. Aggiornare il gestionale:**
```bash
cd ~/zeniith-isp-panel && git pull && php artisan migrate --force && npm run build
```
(la migrazione crea `agent_enrollment_token`; `npm run build` è necessario anche per una
modifica solo Blade - Tailwind non genera le classi nuove senza ricompilare).

**2. Verificare/estendere l'ACL Tailscale**: il proxy deve poter raggiungere il
gestionale (verso opposto di quello già configurato per `RELAY_URL`), sulla porta del
server web del gestionale (non la 8080, quella è del proxy).

**3. Aggiornare il proxy** (VM nella rete del cliente):
```bash
scp ~/zeniith-isp-panel/zeniith-relay-proxy/relay_proxy.py root@<ip-tailscale-proxy>:~/zeniith-relay-proxy/relay_proxy.py
```
Poi, sulla VM proxy, nel `.env` (vedi anche `zeniith-relay-proxy/.env.example`):
```
RELAY_GESTIONALE_URL=http://<ip-tailscale-gestionale>
RELAY_GESTIONALE_HOST=<nome-vhost-del-gestionale-se-serve>
```
E riavviare:
```bash
cd ~/zeniith-relay-proxy && docker compose up -d --build && docker compose ps
```

**4. Verificare il collegamento prima di toccare un PC vero:**
```bash
curl -I -H "Host: <nome-vhost>" http://<ip-tailscale-gestionale>/up
```
Deve rispondere `200 OK`. Poi, dalla VM proxy:
```bash
curl -i -X POST http://localhost:8080/api/relay/agent/enroll -H "Authorization: Bearer token-a-caso" -d '{"hostname":"test"}'
```
Un `401 Unauthorized` (token inventato, ma **arrivato dal gestionale**) conferma che il
giro proxy→gestionale funziona. Un errore diverso (es. "Gestionale non raggiungibile",
"Auto-registrazione non configurata") indica un problema con `RELAY_GESTIONALE_URL`/
`RELAY_GESTIONALE_HOST`/ACL, non con il PC.

**5. Ricompilare l'installer** (obbligatorio dopo ogni modifica a `installer_gui.py`):
```powershell
cd audit-centralizzato
.\build-agent.ps1
```

**6. Testare su UN SOLO PC** prima di distribuire via GPO: lanciare
`ZeniithAgentInstaller.exe`, indirizzo del proxy (es. `http://192.0.2.23:8080` - IP
locale della VM proxy, non Tailscale: dalla rete del cliente proxy e PC si vedono
direttamente), il token di iscrizione copiato dalla scheda cliente, casella "È un token
di iscrizione" spuntata, tipo installazione "Questo PC". Verificare che la macchina
compaia nella scheda cliente (stato "pending", poi attiva entro pochi minuti).

### Distribuzione automatica via GPO (opzionale, sempre disattivabile)

`audit-centralizzato/setup-gpo.ps1` crea da solo un GPO che copia l'installer in SYSVOL e
lo esegue in modalità silenziosa (`--silent --enrollment-token ... --script-name
monitor-local.ps1`) a ogni avvio dei PC del dominio - **script separato, mai chiamato
dall'installazione normale**: si può sempre installare a mano, con o senza GPO, sullo
stesso cliente. Per sicurezza, senza `-TargetOU` il GPO viene creato ma NON collegato a
nessuna unità organizzativa - va collegato a mano dal tecnico solo dopo aver verificato il
funzionamento su un PC di prova (stesso principio del punto 6 sopra), es.:
```powershell
.\setup-gpo.ps1 -InstallerPath .\dist\ZeniithAgentInstaller.exe `
    -ApiUrl "http://192.0.2.23:8080" -EnrollmentToken "il-token-di-iscrizione" `
    -TargetOU "OU=PC Test,DC=esempio,DC=lan"
```

### Limite noto, non ancora costruito

L'auto-registrazione funziona sia in modalità diretta sia via proxy relay (appena
descritto sopra) - non c'è più un limite noto su questo fronte. Resta da fare, quando
serve: automatizzare anche il passo 3 (deploy del proxy) invece di farlo a mano via `scp`
+ modifica manuale del `.env` a ogni aggiornamento.

## 14. Il processo del report mensile: dal bot al cliente

Le sezioni 12 e 13 spiegano **come i dati arrivano** (l'agente sul PC del cliente). Questa
sezione spiega cosa succede **dopo** - dal singolo dato grezzo al documento che il cliente
apre in casella.

### 14.1 Panoramica in un colpo d'occhio

```
PC cliente → agente → MachineReport (1 per PC, 1 per scansione)
                            │
                            ▼
        MachineReportObserver::created() (subito, automatico)
                            │
                            ▼
        UpdateMonthlyMonitoringReport::execute()
        → UN SOLO MonitoringReport per cliente/mese, aggiornato sul posto
                            │
                ┌───────────┴───────────┐
                ▼                       ▼
      campi fissi (grafici,       $report->html
      presenze, sicurezza -       (testo libero,
      mai nel testo libero)       modificabile dal tecnico)
                            │
                            ▼
        draft → prepared → approved → sent
        (workflow, un pulsante per passaggio)
                            │
                            ▼
              print.blade.php (Executive Dashboard
              + report tecnico) → email al cliente
```

### 14.2 Un solo report per cliente/mese, aggiornato sul posto

`UpdateMonthlyMonitoringReport::execute()` gira **subito**, in automatico, ogni volta che
arriva un `MachineReport` da un PC. Cerca (per `customer_id` + mese) il `MonitoringReport`
già esistente - se non c'è lo crea, altrimenti lo aggiorna. Non nasce mai un secondo report
per lo stesso cliente/mese: con decine di PC che mandano dati più volte al giorno, sarebbe
un report diverso ad ogni scansione.

Due categorie di contenuto, tenute rigorosamente separate:

- **Campi fissi** (`pc_status_summary`, `activity_summary`, `presence_summary`,
  `security_scan_summary`, `network_devices_summary`) - ricalcolati automaticamente ad
  ogni report in arrivo, **mai** dentro il testo che il tecnico modifica. Uniscono i dati
  di TUTTE le macchine del cliente nel periodo, non solo dell'ultimo report arrivato (bug
  reale corretto il 9/9/2026 - "perché c'è solo mario.guerra?" - una sola sorgente faceva
  sparire chi era già stato visto da altri PC).
- **`$report->html`** - testo libero che un tecnico scrive/modifica con l'editor (Tiptap).
  Al salvataggio passa da `ReportHtmlSanitizer`: solo i tag/classi previsti sopravvivono
  (niente `<div>`/`<svg>`) - i grafici e le tabelle fisse sopra NON sono qui dentro, quindi
  il tecnico non può romperli scrivendo, ma nemmeno modificarli da lì.

### 14.3 Il flusso di approvazione (draft → prepared → approved → sent)

Quattro stati, in ordine, ognuno con un permesso diverso
(`monitoring_reports.edit`/`.approve`/`.send`) - così la stessa persona non deve
necessariamente preparare, approvare E spedire:

1. **Bozza (`draft`)** - il report esistente in automatico appena arriva il primo dato del
   mese, si aggiorna da solo ad ogni nuovo dato in arrivo. **Generato interamente dal
   motore** (separazione definitiva dall'Editor Documentale, 10/9/2026) - nessuna modifica
   manuale del contenuto, mai.
2. **Preparato (`prepared`)** - un tecnico segna il report pronto per la revisione.
3. **Approvato (`approved`)** - un secondo permesso conferma il contenuto. Da qui si può
   anche autorizzare l'**invio automatico** a una data del mese (es. il 15).
4. **Inviato (`sent`)** - l'email è partita, il documento viene archiviato nelle Cartelle
   del cliente (vedi 14.6).

Da `prepared`/`approved`/`sent` il flusso **non si può più far avanzare direttamente** -
due strade per tornare in bozza:

- **"Riporta in bozza"** (pulsante dedicato, permesso `.approve`) - azzera solo lo stato
  del flusso (va ripreparato/riapprovato/reinviato); tipicamente seguito da "Rigenera dai
  dati più recenti" se serve aggiornare il contenuto prima di una nuova approvazione.
- **"Rigenera dai dati più recenti"** (permesso `.delete`) - riscrive tutto da zero con
  l'ultima fotografia disponibile e riporta il report in bozza.

Un report già inviato si può anche **rimandare** (stesso pulsante "Invia", diventa "Rinvia
HTML al cliente" quando lo stato è `sent`) - utile per un indirizzo sbagliato o per
verificare un cambiamento nel formato, senza dover rifare tutto il giro di approvazione.

**Editor Documentale**: esiste ancora nel gestionale (`window.createReportEditor` in
`resources/js/app.js`, componente TipTap generico) ma dal 10/9/2026 **non è più collegato
al Business Insight** - resta disponibile per futuri moduli (Preventivi, Contratti,
Documentazione, Manuali, Email, Knowledge Base). Nessun cliente aveva mai usato la
modifica manuale del report prima di questa separazione (0 template personalizzati, 0
report mai modificati a mano), quindi il cambiamento non ha comportato nessuna perdita di
contenuto reale.

### 14.4 Executive Dashboard (dal 10/9/2026)

Prima del report tecnico (invariato, sotto), ogni documento apre con una copertina
direzionale ("Zeniith Business Insight") pensata per il titolare, non per il tecnico -
principio guida: *prima la risposta, poi il dato tecnico*. Calcolata **al volo** ad ogni
apertura/invio (mai salvata: `MonitoringReport` corrente + quello del mese precedente
restano l'unica fonte di verità), da `ExecutiveDashboardBuilder`/`ExecutiveSummaryBuilder`:

- **Digital Health Score** - un numero 0-100, media pesata trasparente di copertura
  monitoraggio (25%), salute infrastruttura (30%), Safety Scanner (25%), anomalie
  operative (20%). Con freccia e frase di confronto rispetto al mese precedente.
- **Executive Scorecard** - 5 card (Livello di Attività Digitale, Salute infrastruttura,
  Copertura monitoraggio, Sicurezza endpoint, Anomalie operative), ognuna con icona,
  colore, stato e una breve descrizione.
- **KPI con trend** - PC monitorati/comunicanti, copertura %, attività digitale media,
  fascia operativa media, inattività rilevata, ognuno con il delta rispetto al mese
  precedente quando disponibile.
- **Sintesi** - paragrafi automatici a regole (mai un modello AI: nessuna frase che il
  sistema non possa giustificare con un dato realmente presente nel report).
- **Azioni consigliate** / **Cosa richiede attenzione** / **Cosa è cambiato questo mese** -
  tre liste corte, pensate per essere lette in pochi secondi.

**Tutti questi testi sono personalizzabili dal gestionale**, non scritti nel codice:
Admin → Testi report (root-only, sidebar "Sistema") - ogni frase (titoli, descrizioni,
sintesi, disclaimer) è un template con segnaposto `{variabile}`, modificabile riga per
riga o azzerabile in blocco con "Ripristina valori di fabbrica". Il codice
(`ReportTextResolver`) decide solo QUALE messaggio mostrare e quali variabili sostituire -
mai il testo vero e proprio, che arriva dal database (`report_message_templates`) se
personalizzato, altrimenti dal "di serie" (`ReportMessageDefaults`). Struttura già pronta
per più lingue (colonna `locale`), anche se oggi il gestionale ne usa solo una.

Nota onesta sul limite attuale: "Cosa richiede attenzione" elenca solo conteggi
aggregati (es. "2 PC critici"), non il dettaglio per singolo PC (es. "quale PC ha il
disco pieno") - servirebbe arricchire `pc_status_summary` con un elenco per-PC, previsto
per la Fase 5 del piano (`docs/Zeniith_Business_Insight_-_Roadmap_Completa.md`), non
ancora costruito.

**Principio guida (richiesto esplicitamente, 10/9/2026, "Evoluzione del Business Insight –
Attività Digitale")**: il Business Insight NON misura la produttività, la performance o
l'efficienza delle persone - misura esclusivamente dati oggettivi sull'utilizzo delle
postazioni digitali e sullo stato dell'infrastruttura IT (Attività Digitale, Inattività
Digitale, Presenza Digitale, Utilizzo della Postazione, Continuità Operativa).
L'interpretazione dei dati resta sempre responsabilità dell'azienda cliente. Questo
principio guida ogni evoluzione futura del progetto: nessun testo, KPI o nome di campo
deve introdurre un giudizio sul rendimento individuale.

### 14.5 Due viste diverse, gli stessi dati

- `show.blade.php` (gestionale, interna) - include anche sezioni mai mandate al cliente
  (Apparati di rete, Sicurezza e rete/SSL) e i pulsanti del flusso di approvazione.
- `print.blade.php` (quella che diventa email/PDF per il cliente) - Executive Dashboard +
  solo le sezioni pensate per lui.

Entrambe leggono gli STESSI campi fissi (punto 14.2) - nessun ricalcolo separato, nessun
rischio che le due viste raccontino numeri diversi.

### 14.6 L'invio: corpo breve + report allegato

`SendMonitoringReport` (dal 10/9/2026) non incolla più l'intero report nel corpo
dell'email - prima il cliente si trovava un muro di HTML grezzo nella posta. Ora l'email
ha un corpo breve (`emails/monitoring-report-sent.blade.php`: periodo coperto, cosa è
stato monitorato, riepilogo Perfetto/Buono/Critico) e il report completo (identica vista
di `print.blade.php`) arriva come **file HTML allegato**, scaricabile e apribile con
qualunque browser.
