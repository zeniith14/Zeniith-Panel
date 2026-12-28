# Nuovo sistema di report — solo Zabbix, nessun bot

> Stato: **prima implementazione completata** — report Zabbix nativo generabile
> dal gestionale, con anteprima HTML, tabella PC, popup dettaglio e lettura delle
> metriche principali da Zabbix. Restano aperti il completamento della
> distribuzione GPO/script sui client e la rifinitura degli item mancanti.

## Principio architetturale

Il vecchio sistema (agente Windows installato sui PC, relay, pipeline da Domain
Controller, motore Business Insight) è stato **rimosso completamente**. Il nuovo
sistema si basa su un unico principio:

- **Nessun bot applicativo Zeniith per il report PC.** Il gestionale legge solo
  dati che Zabbix raccoglie nativamente (item standard), tramite item
  configurati lato Zabbix, o tramite file locali generati da GPO/script Windows
  e letti da Zabbix con chiavi native come `vfs.file.contents[]`.
- **Unica eccezione**: uno script di logoff GPO che usa `eventcreate.exe`
  (comando nativo di Windows, presente da Vista in poi) per scrivere un evento
  marcatore nel Windows Event Log quando il logoff è forzato da GPO per
  inattività. Non è considerato "un bot" perché è una funzionalità nativa di
  Windows/GPO, e riusa lo stesso canale dati (`eventlog[]`) già letto da
  Zabbix per tutto il resto — nessun secondo meccanismo di raccolta dati.
- **Seconda eccezione operativa**: per la capacità/velocità massima della scheda
  Ethernet, lo script/GPO Windows aggiorna un file di testo locale in
  `C:\ProgramData\ZeniithTools\network-adapter-max-speed.txt`; Zabbix legge quel
  file con `vfs.file.contents[]`. Questa scelta evita `system.run[]` e i blocchi
  su `cmd.exe` riscontrati sui client.

## Ambito

- **Solo PC** per ora. Server e apparati di rete (switch, access point) restano
  fuori dallo scope attuale, ma la struttura dati/logica va progettata in modo
  da poterli aggiungere in futuro senza riscrivere il sistema.
- **Antivirus/scansione di sicurezza**: rimossa dal nuovo sistema — richiederebbe
  software installato localmente, incompatibile col principio "nessun bot".
- **Aggiornamento del report**: sia automatico (schedulato) sia manuale (su
  richiesta dell'operatore).
- **Flusso di approvazione del report**: resta quello esistente, nessuna
  modifica.

## Tabella principale PC

Colonne:

| Colonna | Contenuto |
|---|---|
| Nome PC | Hostname tecnico del PC. Se disponibile, sotto al nome PC viene mostrato anche l'utente abituale (`Utente: ...`) ricavato dagli eventi Security |
| Punteggio (1-5) | Punteggio oggettivo calcolato da più fattori (vedi sotto) |
| Aggiornamenti | Stato aggiornamenti Windows |
| Velocità rete | Colore + dettaglio (vedi sotto) |
| Ore acceso e sbloccato | Ore in cui il PC è acceso E non in blocco schermo/sospensione. Schermo bloccato, sospensione e spento **non contano** come "acceso" ai fini di questo conteggio |
| Logout | Colore + dettaglio (vedi sotto) |

La tabella HTML implementata è volutamente secca: non mostra IP/DNS, eventi
Windows, spegnimenti anomali o descrizione stato. Ogni cella importante
(`Punteggio`, `Velocità rete`, `Ore acceso e sbloccato`, `Logout`) è cliccabile
e apre un popup, non una riga espansa nella tabella.

### Colonna "Logout"

- Cliccabile: mostra il dettaglio degli orari di logout.
- **Verde** = logout reale, fatto volontariamente dall'utente.
- **Rosso** = logout forzato da GPO per inattività (es. dopo 10 minuti di
  inattività).
- **Problema tecnico**: l'evento Windows generato in entrambi i casi (logoff
  pulito, Event ID 4647/4634) è **identico** — non è possibile distinguere i
  due casi dal solo tipo di evento.
- **Soluzione**: lo script GPO di logoff per inattività scrive, prima di
  effettuare il logoff, un evento marcatore custom nel log eventi tramite
  `eventcreate.exe` (es. `eventcreate /ID 999 /L APPLICATION /T INFORMATION
  /SO "ZeniithGPO" /D "Logoff forzato per inattivita"`). Zabbix legge questo
  evento tramite lo stesso item `eventlog[]` già usato per il resto. Se il
  marcatore precede un 4647/4634, il logout è "forzato" (rosso); altrimenti è
  "reale" (verde).
- Il conteggio delle "ore acceso" si ferma alla schermata di blocco/logout,
  non oltre.
- La GPO di logoff è stata impostata come Scheduled Task utente:
  `User Configuration → Preferences → Control Panel Settings → Scheduled Tasks`,
  con task `Zeniith Idle Logoff`, trigger `At log on`, azione PowerShell verso
  `\\esempio.lan\SYSVOL\esempio.lan\scripts\zeniith-idle-logoff.ps1`,
  `-LogoutAfterSeconds 900 -CheckEverySeconds 30`.
- Correzione già fatta nella GPO: usare `Scheduled Task (At least Windows 7)`,
  nome task senza ritorni a capo/spazi finali, e rimuovere i vincoli batteria
  (`DisallowStartIfOnBatteries=false`, `StopIfGoingOnBatteries=false`).

### Colonna "Velocità rete"

- Mostra solo un colore, in base alla velocità di collegamento attuale
  (link speed):
  - **Verde** = 1000 Mbps
  - **Giallo** = 100 Mbps
  - **Rosso** = 10 Mbps
- Cliccabile: la spiegazione copre **solo il caso in cui il PC sta andando più
  lento di quanto la sua scheda di rete potrebbe fare** (es. "sta andando a
  100 Mbps ma la scheda di rete supporta 1000 Mbps → probabile problema di
  cavo/switch/porta da controllare"). Se non c'è questo margine (la scheda è
  già al massimo che può dare), non si segnala nessun problema aggiuntivo.
- Deve riconoscere e segnalare esplicitamente se il collegamento è **WiFi**
  (es. "con WiFi") per distinguerlo da un collegamento cablato.
- La velocità effettiva/negoziata viene letta dall'item Zabbix
  `Velocità link Ethernet`.
- La velocità massima/capacità scheda viene letta dall'item Zabbix
  `Velocità massima scheda Ethernet`, che usa
  `vfs.file.contents["C:\ProgramData\ZeniithTools\network-adapter-max-speed.txt"]`.
- Il report distingue i due casi:
  - scheda capace di più ma link più basso: messaggio su cavo/porta/switch;
  - scheda limitata allo stesso valore del link: messaggio "limite della scheda".

### Punteggio PC (1-5)

- Calcolato in modo oggettivo da più fattori: aggiornamenti, ore attive,
  logout forzati da GPO, velocità di rete, ecc.
- Fattori esatti e pesi da definire in fase di progettazione tecnica.

## Configurabilità dal gestionale (requisito trasversale)

Tutto ciò che oggi sarebbe "hardcoded" nel codice deve invece essere
**modificabile dal gestionale stesso**, in modo semplice e veloce, senza
intervento sul codice:

- Le **soglie di colore** (es. i valori 1000/100/10 per la velocità di rete)
- I **pesi** di ogni fattore che compone il punteggio PC
- Quali fattori contano nel punteggio e quali no (possibilità di disattivarli)

Questo introduce un modulo nuovo, non presente nel sistema originale: una
schermata di amministrazione "Regole di punteggio" (nome provvisorio), con
validazione per evitare configurazioni inconsistenti (es. soglia rossa
maggiore della soglia verde).

## Item Zabbix da tenere nel template

### Eventi sessione Windows

```text
Nome: Windows Security session events
Tipo: Agente Zabbix (attivo)
Chiave: eventlog[Security,,,,4624|4634|4647|4800|4801,,skip]
Tipo di informazione: Log
Intervallo: 1m
Storico: 31d
```

### Marker logout forzato Zeniith

```text
Nome: Zeniith GPO forced logout marker
Tipo: Agente Zabbix (attivo)
Chiave: eventlog[Application,,,,999,,skip]
Tipo di informazione: Log
Intervallo: 1m
Storico: 31d
```

### Velocità link Ethernet effettiva

```text
Nome: Velocità link Ethernet
Tipo: Agente Zabbix (attivo)
Chiave: system.run["powershell.exe -NoProfile -Command \"(Get-NetAdapter | Where-Object {$_.Status -eq 'Up' -and $_.InterfaceDescription -notmatch 'Tailscale|Virtual|VPN|Hyper-V'} | Select-Object -First 1).LinkSpeed\""]
Tipo di informazione: Testo
Intervallo: 1m
Storico: 31d
```

Nota: questo item usa ancora `system.run[]`; funziona dove `system.run[]` e
l'esecuzione di `cmd.exe` sono consentiti. Per nuovi item custom preferire
`vfs.file.contents[]`.

### Velocità massima scheda Ethernet

```text
Nome: Velocità massima scheda Ethernet
Tipo: Agente Zabbix (attivo)
Chiave: vfs.file.contents["C:\ProgramData\ZeniithTools\network-adapter-max-speed.txt"]
Tipo di informazione: Testo
Intervallo: 1h
Storico: 31d
```

Il file deve esistere sui client e contenere un valore testuale come:

```text
1,0 Gbps
```

Test locale di riferimento:

```powershell
& "C:\Program Files\Zabbix Agent 2\zabbix_agent2.exe" -t 'vfs.file.contents["C:\ProgramData\ZeniithTools\network-adapter-max-speed.txt"]'
```

Risultato atteso:

```text
vfs.file.contents[C:\ProgramData\ZeniithTools\network-adapter-max-speed.txt][s|1,0 Gbps]
```

## Stato implementazione gestionale

- Route e schermate report create sotto `/clients/{customer}/monitoring-reports`.
- Pulsante **Anteprima report** presente.
- HTML report salvato in `MonitoringReport::html`.
- Popup stile BusinessInsight implementati per punteggio, rete, ore e logout.
- Il report usa il nome PC come intestazione principale e mostra l'utente
  abituale solo come informazione secondaria.
- Il backend legge la chiave nuova `vfs.file.contents[...]` per la velocità
  massima scheda.

## Aperto / da chiarire prima dell'implementazione

1. Distribuzione completa sui client del file
   `C:\ProgramData\ZeniithTools\network-adapter-max-speed.txt` e dello script che
   lo aggiorna.
2. Verifica definitiva del refresh active check/hostname sugli host Zabbix dove
   `vfs.file.contents[]` funziona localmente ma non appare ancora in Latest data.
3. Verifica definitiva della GPO `Zeniith Idle Logoff` sui prossimi logon degli
   utenti reali.
4. Fattori esatti e pesi di default del punteggio PC (in attesa che l'utente
   finisca di specificare le altre tabelle/sezioni del report).
5. Struttura dati e schermata per la configurabilità di soglie/pesi.
