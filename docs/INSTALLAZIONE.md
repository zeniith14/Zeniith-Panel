# Installare e aggiornare Zeniith Panel

Servono solo **Git** e **Docker** con Compose (su Windows e macOS: Docker
Desktop, avviato). PHP, Node e database stanno nei container.

```bash
git clone https://github.com/zeniith14/Zeniith-Panel.git
cd Zeniith-Panel
```

Negli esempi `sh panel.sh` vale per Linux e macOS. Su Windows usa
`.\panel.ps1` con gli stessi comandi; se Windows blocca lo script:
`powershell -ExecutionPolicy Bypass -File .\panel.ps1 install`.

## Provarlo sul tuo PC

```bash
sh panel.sh install
```

La prima volta scarica le immagini e le librerie, quindi richiede qualche
minuto. Poi apri <http://localhost:8000> e segui il wizard:

1. **Database**: "Su questo dispositivo" con SQLite, MySQL o PostgreSQL è già
   pronto. "Rete locale" e "Cloud" chiedono i dati di un database tuo.
2. **Plugin**: scegli quali accendere. Si cambiano quando vuoi da
   Impostazioni → Plugin.
3. **Amministratore**: nome, email e password del primo utente.

## Metterlo su un server

```bash
sh panel.sh install --server https://gestionale.esempio.it
```

Rispetto al PC: il pannello gira in modalità produzione, la porta 8000 risponde
solo dal server stesso e davanti c'è il reverse proxy (Nginx Proxy Manager,
porte 80 e 443).

1. **Completa il wizard prima di puntare il dominio**, perché chi ci arriva per
   primo diventa amministratore. Dal tuo PC apri un tunnel e vai su
   <http://localhost:8000>:

   ```bash
   ssh -L 8000:localhost:8000 -L 8181:localhost:81 utente@server
   ```

2. Apri <http://localhost:8181> (l'amministrazione del proxy) e crea il tuo
   accesso; se propone quello predefinito, cambialo subito.
3. Fai puntare il dominio al server, poi in "Proxy Hosts" aggiungi il dominio con
   Forward Hostname `nginx`, porta `80`, e nella scheda SSL richiedi il
   certificato.

I database inclusi non sono raggiungibili dall'esterno ma hanno password di
prova. Per usarne una tua, scrivi `DB_PASSWORD` e `DB_ROOT_PASSWORD` in `.env`
**prima** di installare, e nel wizard scegli "Rete locale" con host `db`.

Per le email (inviti, notifiche, fatture) compila le righe `MAIL_*` in `.env`,
poi lancia `docker compose restart app scheduler queue`.

## Aggiornare

```bash
sh panel.sh update
```

Fa nell'ordine: pagina di manutenzione, **copia di sicurezza**, `git pull`,
librerie, CSS e JavaScript, tabelle del database, riavvio. Se la copia non
riesce si ferma prima di toccare qualcosa.

Gli script riconoscono da soli il sistema (Windows, macOS, Ubuntu, Debian e
altri Linux) e, se manca qualcosa, indicano la guida giusta.

Il pannello ha versioni numerate (file `VERSION`). Quando su GitHub ne esce una
più nuova, l'amministratore vede un avviso con le novità e il comando da
lanciare sul server. Il controllo contatta `api.github.com` una volta al giorno;
per spegnerlo scrivi `UPDATE_CHECK=false` in `.env`.

Se l'installazione è precedente a `panel.sh`, la prima volta lancia `git pull` e
poi `sh panel.sh update --no-pull`.

## Copie di sicurezza

```bash
sh panel.sh backup
```

Ogni copia sta in `backups/<data-ora>/` e contiene il database, i file caricati
e `.env` (con le password e la chiave dell'applicazione: trattala come un
segreto). Le copie non vengono cancellate da sole e restano sulla stessa
macchina: **portane una anche altrove**.

Con un database PostgreSQL esterno viene salvato lo schema `public`. Se il suo
server è più recente della versione 16, la copia fallisce e l'aggiornamento non
parte: usa gli strumenti del tuo fornitore.

### Tornare a una copia

```bash
sh panel.sh restore backups/20260101-120000
```

Database e file tornano a quel momento: quello inserito dopo si perde, e lo
script chiede conferma.

Su una macchina nuova: clona il progetto, copia la cartella della copia in
`backups/`, estrai la configurazione con
`tar -xzf backups/20260101-120000/file.tar.gz .env`, poi lancia `install` e
`restore`.

## Se qualcosa va storto

Un aggiornamento interrotto lascia il pannello in manutenzione, così nessuno
scrive dati a metà. Leggi l'errore a schermo; i registri sono in
`docker compose logs` e `storage/logs/laravel.log`.

- **Errore passeggero** (rete, spazio su disco): risolvilo e rilancia
  `sh panel.sh update --no-pull`.
- **Il problema è la nuova versione**: nella cartella della copia, `versione.txt`
  dice da dove venivi.

  ```bash
  git checkout <versione>
  sh panel.sh restore backups/<data-ora>
  sh panel.sh update --no-pull
  ```

  Per seguire di nuovo gli aggiornamenti: `git checkout main`.

Non usare `docker compose down -v`: l'opzione `-v` cancella i database.

## Pubblicare una versione (per chi sviluppa)

1. Scrivi il nuovo numero in `VERSION` (es. `1.1.0`), fai commit e push.
2. Su GitHub, in "Releases", crea una versione con tag `v1.1.0` e scrivi le
   novità: è il testo che vedranno gli amministratori.

L'avviso confronta solo numeri nella forma `1.2.3`; bozze e pre-release non contano.
