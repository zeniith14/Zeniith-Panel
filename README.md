# Zeniith Panel

[![Test](https://github.com/zeniith14/Zeniith-Panel/actions/workflows/test.yml/badge.svg)](https://github.com/zeniith14/Zeniith-Panel/actions/workflows/test.yml)
[![Licenza: AGPL v3](https://img.shields.io/badge/licenza-AGPL--3.0--or--later-blue)](LICENSE)

Un gestionale open source, in italiano, che ti installi dove vuoi: clienti,
vendite, fatture, assistenza, magazzino, progetti e personale in un solo posto.
Il nucleo è piccolo e tutto il resto sono plugin che accendi solo se ti servono.
È nato per gli operatori internet, che trovano anche rete, attivazioni e
centralino.

**[Prova la demo](https://zeniith.giuseppecarbonedev.com)**: entra con
`demo@example.com` e password `demo-zeniith`. I dati sono inventati e vengono
ripristinati ogni notte.

![Elenco clienti](docs/screenshots/clienti.jpg)

| Pipeline commerciale | Ticket di assistenza |
|---|---|
| ![Pipeline commerciale](docs/screenshots/pipeline.jpg) | ![Ticket di assistenza](docs/screenshots/assistenza.jpg) |
| **Mappa dei clienti** | **Ordini di lavoro** |
| ![Mappa dei clienti](docs/screenshots/mappa.jpg) | ![Ordini di lavoro](docs/screenshots/ordini-di-lavoro.jpg) |
| **Plugin da accendere e spegnere** | |
| ![Elenco dei plugin](docs/screenshots/plugin.jpg) | |

## Installazione

Servono Git e Docker.

```bash
git clone https://github.com/zeniith14/Zeniith-Panel.git
cd Zeniith-Panel
sh panel.sh install        # su Windows: .\panel.ps1 install
```

Poi apri <http://localhost:8000> e segui il wizard: database, plugin,
amministratore. Nessun file da modificare a mano.

| Comando | Cosa fa |
|---|---|
| `sh panel.sh install --server <indirizzo>` | Installa su un server, dietro un reverse proxy con certificato. |
| `sh panel.sh update` | Salva una copia, poi scarica la nuova versione e aggiorna il database. |
| `sh panel.sh backup` | Copia di database, file caricati e configurazione. |
| `sh panel.sh restore backups/<cartella>` | Torna a una copia. |

Tutti i dettagli nella [guida di installazione](docs/INSTALLAZIONE.md).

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
non c'è, si accendono solo quelli con `"default": true` nel loro `plugin.json`.

Danea si sceglie nel passo del database del wizard, solo con un database locale
SQLite o MySQL. Su un pannello già installato si accende e si spegne con
`php artisan panel:connector panel/danea-sync` (aggiungi `--off` per spegnerlo).

### Plugin disponibili

| Area | Plugin |
|---|---|
| Clienti e vendite | Pipeline commerciale, Vendite, Abbonamenti, Appuntamenti, Firma elettronica, Noleggio |
| Amministrazione | Fatturazione (con XML FatturaPA; l'invio allo SdI non è incluso), Contabilità, Analisi, Approvazioni |
| Assistenza e interventi | Assistenza, Riparazioni, Manutenzione, Live chat |
| Magazzino e produzione | Magazzino, Acquisti, Produzione, Qualità, Punto vendita |
| Progetti e persone | Progetti, Da fare, Calendario, Pianificazione, Risorse Umane, Presenze, Competenze e valutazioni, Selezione del personale, Pranzi |
| Comunicazioni e web | Comunicazioni e Telefono, Marketing, Sito web, Negozio online, Forum, Corsi, Eventi, Sondaggi, Knowledge |
| Operatori internet | Rete, Servizi e provisioning, Centralino Grandstream UCM |
| Collegamenti | Danea EasyFatt |

I documenti, gli ordini di lavoro, i ruoli e le squadre fanno parte del nucleo.
La descrizione di ogni plugin è nel suo `packages/<nome>/plugin.json`.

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

## Sviluppo

Il progetto usa Laravel 13, PHP 8.4, Blade, Alpine e Tailwind, con SQLite,
MySQL 8.4 o PostgreSQL 16.

Dopo `install` la cartella è montata nei container. Dopo una modifica a CSS o
JavaScript: `docker compose --profile build run --rm node`. Dopo una modifica a
job o plugin: `docker compose restart queue`.

```bash
docker compose exec app php artisan test
```

`phpunit.xml` copre sia `tests/{Unit,Feature}` del core sia
`packages/*/tests/{Unit,Feature}` di ogni plugin. A ogni modifica GitHub lancia
i test, le migrazioni su MySQL e PostgreSQL e un'installazione da zero
([`.github/workflows/test.yml`](.github/workflows/test.yml)).

Senza Docker servono PHP 8.4, Composer 2, Node.js 22 e un database:
`composer setup`, poi `php artisan serve`.

## Licenza

Tutto il progetto (core + plugin in `packages/*`) è rilasciato sotto
GNU Affero General Public License v3.0 o successiva (AGPL-3.0-or-later).
Vedi il file `LICENSE` per il testo completo.
