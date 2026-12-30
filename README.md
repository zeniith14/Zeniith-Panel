# Zeniith Panel

Piattaforma modulare di gestione per ISP: clienti, sedi, servizi, rete,
provisioning e telefonia, con un'architettura **core + plugin** ispirata a
progetti come Frappe/ERPNext — un nucleo generico (clienti, sedi, documenti,
ticket, ordini di lavoro, ruoli/permessi) più una serie di pacchetti Composer
indipendenti che aggiungono funzionalità verticali specifiche a chi ne ha
bisogno, senza appesantire chi non le usa.

Costruita su Laravel 13 / PHP 8.4.

## Architettura

Il progetto è un'app Laravel "core" che carica una serie di pacchetti locali
sotto `packages/*`, dichiarati come dipendenze Composer via path repository
(`"repositories": [{"type": "path", "url": "packages/*"}]`). Ogni plugin è un
package autonomo con il proprio namespace PSR-4, il proprio Service Provider,
le proprie migrazioni, rotte, viste e test — installabile o rimovibile senza
toccare il core.

Dove un plugin aggiunge una relazione a un modello del core (es. un cliente
che ha assegnazioni IP), il core non conosce mai la classe del plugin
direttamente: la relazione viene registrata a runtime dal Service Provider del
plugin (`Model::resolveRelationUsing()`), e ogni punto del core che la
consuma controlla prima se la relazione/rotta esiste (`isRelation()`,
`Route::has()`). Il risultato è che il core continua a funzionare, con le
sezioni interessate semplicemente assenti dall'interfaccia, anche se uno o
più plugin non sono installati o sono spenti.

I plugin si scelgono nel wizard di installazione e si accendono o spengono in
qualunque momento da **Sistema → Plugin** (solo root). Di un plugin spento non
viene caricato il Service Provider, quindi non esistono rotte, menu, permessi
né migrazioni; i suoi dati restano nel database e tornano visibili quando lo
si riaccende. La scelta è salvata in `storage/app/plugins.json`: se il file
non c'è, restano spenti i plugin verticali (Rete, Servizi e provisioning, Danea,
Centralino) e attivi gli altri.

Danea si sceglie nel passo del database del wizard, solo con un database locale
SQLite o MySQL. Su un pannello già installato si accende e si spegne con
`php artisan panel:connector panel/danea-sync` (aggiungi `--off` per spegnerlo).

### Plugin disponibili

| Pacchetto | Cosa fa |
|---|---|
| `panel/analytics` | Dashboard di business: ricavi ricorrenti, clienti persi e, se attivi, dati di fatturazione e pipeline. |
| `panel/billing` | Scadenziario interno di fatture e pagamenti. Non emette fatture elettroniche. |
| `panel/helpdesk` | Assistenza clienti: ticket con kanban, team, SLA, note interne e ricezione via email. |
| `panel/crm-pipeline` | Pipeline commerciale: lead per stadio, attività e conversione in cliente. |
| `panel/danea-sync` | Sincronizzazione anagrafiche clienti da Danea EasyFatt (Firebird): import contatti, profili, stato sync. |
| `panel/isp-network` | Infrastruttura di rete fisica (PoP, rack, nodi, link, uplink), BRAS/RADIUS (NetworkKit, FreeRADIUS NAS) e IPAM (blocchi, subnet, indirizzi, assegnazioni IP). |
| `panel/isp-provisioning` | Orchestrazione servizi: ciclo di vita del provisioning PPPoE (job in coda + adapter di rete pluggable) e controllo live dei servizi (sessioni/traffico/ping sul BRAS). Dipende da `isp-network`. |
| `panel/voip-ucm` | Integrazione col centralino Grandstream UCM (telefonia) di una sede: configurazione CDR API, mappatura interno→dipendente e statistiche chiamate per il report mensile. |

Ogni plugin vive sotto `packages/<nome>/` con questa struttura:

```
packages/<nome>/
├── composer.json         # dipendenze, anche verso altri plugin
├── plugin.json           # nome, descrizione, icona, permessi, voci di menu
├── src/                  # Modules\<Nome>\... (controller, servizi, modelli, job, ...)
├── database/migrations/
├── database/factories/
├── resources/views/      # namespace di vista "<nome>::..."
├── routes/web.php
└── tests/{Feature,Unit}/
```

`plugin.json` è ciò che rende un pacchetto un plugin: basta aggiungerlo a un
pacchetto installato con Composer perché compaia nell'elenco.

```json
{
    "name": "Assistenza",
    "description": "Una frase che spiega a cosa serve.",
    "icon": "phone",
    "default": true,
    "permissions": {
        "helpdesk": { "label": "Assistenza", "actions": { "view": "Vedere" } }
    },
    "menu": [
        { "label": "Assistenza", "route": "helpdesk.index", "active": "helpdesk.*", "permission": "helpdesk.view" }
    ]
}
```

`default` indica se è già selezionato nel wizard, `icon` è un nome tra quelli di
`resources/views/components/icon.blade.php`. `permissions`, `menu`, `area` e `roles` sono facoltativi. `area` dice sotto quale voce del menu laterale compaiono le pagine del plugin: `clienti`, `vendite`, `amministrazione`, `assistenza`, `magazzino`, `progetti`, `personale`, `comunicazioni` o `marketing`; senza, finiscono in "Altro".

`roles` aggiunge permessi del plugin ai ruoli pronti di **Ruoli e permessi**,
per chiave del ruolo (le chiavi sono in `app/Support/Roles/RoleTemplates.php`):
`"roles": { "assistenza": ["helpdesk.view"] }`.

## Requisiti

- PHP 8.4+
- Composer 2
- Node.js 22+ / npm (asset Vite + Tailwind)
- MySQL/MariaDB (SQLite va bene per lo sviluppo locale)

## Installazione

```bash
git clone <url-del-repo> zeniith-panel
cd zeniith-panel

composer install
cp .env.example .env
npm install
npm run build   # oppure `npm run dev` in sviluppo

php artisan serve   # o il tuo webserver/Docker, vedi sotto
```

(`.env` serve com'è, senza modificarlo: `APP_KEY` viene generata da sola al
primo avvio se è vuota, e il resto lo configura il wizard qui sotto.)

Apri l'app nel browser: se non è ancora installata, qualunque pagina
reindirizza automaticamente al **wizard di installazione** (`/install`).
Da lì, senza mai dover aprire o modificare `.env` a mano:

1. **Database** — scegli sqlite, MySQL locale (Docker) o MySQL/MariaDB su
   un server cloud (vedi anche ".env.example" per i dettagli di ogni
   opzione). Il wizard testa davvero la connessione prima di salvarla, poi
   crea le tabelle del core.
2. **Plugin** — scegli quali attivare, anche nessuno. Quelli richiesti da un
   altro plugin vengono selezionati da soli.
3. **Account amministratore** — nome, email, password: questo sarà l'unico
   modo per creare il primo utente root. Una volta creato, il wizard si
   chiude per sempre (nessun modo di tornare indietro o crearne un secondo
   da qui).

Per chi preferisce comunque configurare `.env` a mano (es. per uno script
di deploy automatizzato) resta possibile: basta valorizzare `DB_*` prima
del primo avvio e lanciare `php artisan migrate --force` più
`php artisan user:make-root email@esempio.it` dopo essersi registrati da
`/register` — in quel caso il wizard rileva che il database è già pronto e
con un root esistente, e non compare più.

## Sviluppo con Docker

È incluso un `docker-compose.yml` con tutto il necessario (app, nginx, MySQL,
PostgreSQL, scheduler, coda): sul PC serve solo Docker con Compose. Sostituisce
i passaggi della sezione "Installazione" dopo il `git clone`:

```bash
cp .env.example .env
cp docker-compose.override.example.yml docker-compose.override.yml

docker compose up -d --build
docker compose exec app composer install
docker compose --profile build run --rm node      # compila CSS e JS
docker compose restart app scheduler queue
```

Poi apri http://localhost:8000 e segui il wizard. Finché `composer install` e la
compilazione non sono finiti, la pagina dà errore: è normale.

- `docker-compose.override.yml` serve solo a pubblicare la porta 8000 sul tuo
  PC. Su un server non crearlo: si entra dal reverse proxy incluso, come
  spiegato in cima a `docker-compose.yml`.
- Il reverse proxy usa le porte 80, 443 e 81. Se sono occupate, avvia solo i
  servizi che servono: `docker compose up -d --build app nginx db db-pgsql scheduler queue`.
- Le password dei database inclusi sono di sola prova: per un uso reale imposta
  `DB_PASSWORD` e `DB_ROOT_PASSWORD` in `.env` prima del primo avvio, e nel
  wizard scegli "Rete locale" con host `db`.

## Database: locale o cloud

Non serve nessuna modifica al codice per scegliere dove gira il database:
Laravel legge sempre le stesse variabili `DB_*` da `.env` (vedi
`config/database.php`), e lo stesso identico elenco è anche quello che
propone il wizard di installazione (`/install`). In `.env.example` ci sono
quattro blocchi pronti, commentati:

1. **sqlite** — sviluppo locale su un PC, zero configurazione (default).
2. **MySQL locale/Docker** — il servizio `db` di questo `docker-compose.yml`.
3. **MySQL/MariaDB cloud** — un VPS, PlanetScale, AWS RDS, DigitalOcean
   Managed Database o qualunque server raggiungibile da internet: basta
   cambiare `DB_HOST` con l'hostname pubblico del provider (e, se richiede
   TLS, valorizzare `MYSQL_ATTR_SSL_CA` col certificato CA fornito dal
   provider).
4. **PostgreSQL su un provider cloud gratuito** — Supabase o Neon hanno
   entrambi un piano free permanente con un vero database Postgres
   gestito (Supabase: 2 progetti attivi, 500 MB ciascuno; Neon: fino a 100
   progetti, 1 GB ciascuno). `DB_SSLMODE=require` basta, senza certificato
   CA a parte, con entrambi.

Per passare dall'uno all'altro: scommenta il blocco che ti serve in `.env`
e rilancia `php artisan migrate` (o, in Docker,
`docker compose exec app php artisan migrate --force`) — oppure, più
semplice, scegli il tipo di database direttamente nel wizard di
installazione, che fa il test di connessione e lancia le migrazioni da
solo. Il container `db` locale del docker-compose continua a partire
comunque in background anche se punti a un database cloud: non serve
spegnerlo, resta solo inutilizzato.

## Mettere il pannello su internet

1. Completa il wizard `/install` **prima** di puntare il dominio: finché non è
   finito, il primo che arriva diventa l'amministratore.
2. In `.env`: `APP_ENV=production`, `APP_DEBUG=false`,
   `APP_URL=https://il-tuo-dominio`, password vere in `DB_PASSWORD` e
   `DB_ROOT_PASSWORD` (prima del primo avvio di MySQL).
3. In `.env`: `NPM_ADMIN_BIND=127.0.0.1` e cambia subito l'accesso di Nginx
   Proxy Manager. Non usare `docker-compose.override.yml` (porta 8000 aperta).
4. Non lanciare `db:seed` senza `--class=PermissionSeeder`.

Per azzerare un'installazione con MySQL o PostgreSQL basta svuotare il
database: il wizard torna disponibile. Il file `storage/app/installed.lock` lo
tiene chiuso solo quando il database non risponde.

## Test

```bash
php artisan test
```

`phpunit.xml` copre sia `tests/{Unit,Feature}` del core sia
`packages/*/tests/{Unit,Feature}` di ogni plugin.

## Licenza

Tutto il progetto (core + plugin in `packages/*`) è rilasciato sotto
GNU Affero General Public License v3.0 o successiva (AGPL-3.0-or-later).
Vedi il file `LICENSE` per il testo completo.
