# Integrazione Zeniith AI Voice (GUI-CHIAMATE) col gestionale

## Contesto

`GUI-CHIAMATE` è un assistente vocale AI già funzionante (Asterisk/FreePBX →
Voice API → Gateway con STT Groq/Whisper, LLM Gemini/Ollama, TTS Piper) che
risponde alle chiamate dei clienti. Oggi è completamente scollegato dal
gestionale: non sa chi sta chiamando, non registra da nessuna parte cosa si
sono detti, e non apre ticket/interventi da solo.

Obiettivo: quando arriva una chiamata, il bot deve riconoscere il numero,
salutare il cliente per nome, accorgersi se il gestionale segnala già un
guasto per lui, fare qualche domanda di verifica di base, e alla fine aprire
da solo un ticket Zammad + un ordine di lavoro con un riassunto di cosa si
sono detti - tutto visibile poi nella scheda cliente del gestionale.

Decisioni prese con l'utente:
- Il numero del chiamante non arriva oggi a `voice_api.py` (solo un
  `session_id` generico) - va aggiunto al dialplan Asterisk (fuori da questo
  repository per scelta, vedi il README di GUI-CHIAMATE) quando saremo
  pronti a implementare, con accesso diretto alla configurazione reale.
- Rilevazione del guasto: per ora **ordine di lavoro aperto** sulla sede
  (segnale semplice, già esistente) - l'utente ha specificato che più avanti
  arriverà un modello di infrastruttura di rete più ricco (nodi, POP, rack,
  IP link, BRAS, IP pubblici, FreeRADIUS...) che potrà arricchire questo
  controllo in futuro: non va costruito ora, il codice va scritto in modo
  che aggiungere una fonte in più (es. Zabbix) resti facile.
- Le domande di verifica di routine (es. "ha riavviato il modem?") sono
  tutte da progettare/costruire ora, pronunciate dallo stesso assistente
  vocale (Piper), non audio pre-registrati separati.
- Nel gestionale basta la **trascrizione testuale** della chiamata, non
  serve conservare/riascoltare l'audio.

## Architettura del flusso

```
Asterisk (dialplan, fuori da questo repo)
  → passa CALLERID(num) a voice-api insieme all'audio
       ↓
voice-api/voice_api.py (/process)
  → al PRIMO turno di una chiamata (session nuova):
      POST gestionale /api/voice/lookup-caller {phone}
      → { customer, sites[], has_active_fault, fault_summary }
      → POST gestionale /api/voice/calls {caller_number, customer_id?}
        (crea la riga, ritorna call_id da tenere in sessione)
  → costruisce il saluto (deterministico, non generato dall'LLM):
      - cliente trovato, nessun guasto: "Buon{giorno/pomeriggio/sera} {nome},
        come posso aiutarla?"
      - cliente trovato, guasto aperto: saluto + "Ho notato che non
        funziona {apparato/oggetto guasto}, mi sta chiamando per quello?"
      - cliente con più sedi, non ancora determinata: prima di procedere
        chiede "Mi conferma per quale sede: {sede1} o {sede2}?"
      - cliente non riconosciuto: saluto generico, continua come oggi
  → dopo il saluto, sequenza di domande di verifica di base (nuova, vedi
    sotto), poi chiusura: "Perfetto {nome}, ho aperto il ticket numero {N},
    un nostro operatore la prenderà in carico il prima possibile."
  → alla chiusura chiamata (fine_chiamata=true o timeout sessione):
      POST gestionale /api/voice/calls/{call_id}/finalize
      {transcript, summary, customer_site_id}
      → il gestionale crea il ticket Zammad + il WorkOrder collegato,
        torna il numero ticket
       ↓
Gestionale (scheda cliente, nuova tab/sezione "Telefonate AI")
  → elenco chiamate: data/ora, sede, riassunto, trascrizione, esito,
    link al ticket Zammad e all'ordine di lavoro creati
```

## Lato gestionale (Laravel)

**Autenticazione**: nuovo middleware `voice.token`
(`app/Http/Middleware/VerifyVoiceAiToken.php`), copia esatta di
`VerifyAuditToken` (bearer token statico da `config('services.voice_ai.token')`,
env `VOICE_AI_TOKEN`) - stesso pattern di `audit.token`/`agent.token`/
`danea.token` già esistenti, registrato in `bootstrap/app.php`.

**Nuova tabella `voice_calls`** (migrazione dedicata):
`customer_id` (nullable, se il numero non matcha nessun cliente),
`customer_site_id` (nullable, valorizzato quando il bot determina la sede),
`caller_number`, `started_at`, `ended_at`, `transcript` (json, array di
`{role, text, at}`), `summary` (text), `outcome` (string:
`resolved_self_service`/`ticket_created`/`unmatched`/`hangup`),
`zammad_ticket_id` (nullable), `work_order_id` (nullable, FK).
Modello `VoiceCall` con relazioni `customer()`, `customerSite()`,
`workOrder()`.

**Nuovo controller** `app/Http/Controllers/Api/VoiceAssistantController.php`,
rotte sotto `Route::middleware('voice.token')->prefix('voice')->group(...)`
in `routes/api.php`:

- `POST /api/voice/lookup-caller` — body `{phone}`. Normalizza il numero
  (spazi/prefisso +39), cerca prima su `Customer.phone`, poi su
  `DaneaCustomerContact.phone` per trovare il cliente. Se trovato: elenca le
  sue `sites` (id, name, address - per farle leggere dal bot se sono più di
  una), e controlla se ha un `WorkOrder` con `status` aperto (non
  completato/annullato) sulla sede risolta o su una qualunque delle sue
  sedi (finché la sede non è nota) - se sì, ritorna `has_active_fault: true`
  + il `title`/apparato di quell'ordine come `fault_summary`. Isolare questo
  controllo di "guasto attivo" in un metodo/Action dedicato
  (`CustomerHasActiveFault` o simile) così aggiungere Zabbix o
  l'infrastruttura di rete in futuro tocca un solo punto.
- `POST /api/voice/calls` — crea la riga `VoiceCall` (caller_number,
  customer_id se già noto), ritorna l'id.
- `PATCH /api/voice/calls/{voiceCall}` — aggiorna `customer_site_id` quando
  il bot la determina a metà chiamata (facoltativo, solo se comodo per il
  bot tenerla aggiornata).
- `POST /api/voice/calls/{voiceCall}/finalize` — riceve `transcript`,
  `summary`, `customer_site_id` (se non già impostata). Se c'è un
  `customer_id` e una `customer_site_id` risolta: crea il ticket Zammad
  riusando **esattamente** la logica già in
  `TicketsController::store()`/`ZammadApiService::createTicket()` (stesso
  flusso `guess:<email>`, stessa sincronizzazione organizzazione) - se il
  cliente non ha un'email utilizzabile, salta la creazione Zammad ma crea
  comunque il WorkOrder e lo segnala nella risposta; crea un `WorkOrder`
  (customer_site_id, title breve dal riassunto, description = summary
  completo, status di default, `technician_id` null = pool non assegnato,
  stesso pattern già usato per gli ordini creati da un `SystemAlert` in
  `SystemAlertWorkOrderController`). Salva gli id collegati su `VoiceCall`,
  segna `outcome = 'ticket_created'`, ritorna `{ticket_number, work_order_id}`
  perché il bot li legga al telefono.

**UI**: nuova sezione nella scheda cliente (tab "Assistenza", accanto agli
Ordini di lavoro - `resources/views/clients/show.blade.php`) "Telefonate AI":
elenco chiamate di quel cliente con data/ora, sede, badge esito colorato
(stesso stile `zn-badge` delle altre sezioni), riassunto sempre visibile,
trascrizione completa dentro un `<details>` (stesso pattern già usato per
"Presenze per PC"), link al ticket Zammad/ordine di lavoro se creati.
Permesso: riusa `clients.view` (dato scoped al cliente, stesso criterio di
Safety Scanner/Presenze - nessun nuovo permesso dedicato).

## Lato GUI-CHIAMATE (voice-api + gateway)

**Config**: nuove env `GESTIONALE_API_URL` e `VOICE_AI_TOKEN` (deve
combaciare col valore nel `.env` del gestionale) in `voice-api/voice_api.py`
e/o un nuovo piccolo modulo `gestionale_client.py` con le funzioni
`lookup_caller()`, `create_call()`, `finalize_call()` (wrapper HTTP con
timeout brevi e fallback silenzioso se il gestionale non risponde - una
chiamata non deve fallire per un problema di rete verso il gestionale).

**Stato di sessione esteso**: `conversation_sessions[session_id]` (già
esistente per la history LLM) guadagna i campi `customer`, `sites`,
`has_active_fault`, `fault_summary`, `resolved_site_id`, `stage`
(`greeting` → `asking_site` se serve → `troubleshooting` → `closing`),
`call_id` (id lato gestionale), `transcript` (accumulata ad ogni turno,
non solo l'ultimo).

**Nuova macchina a stati dentro `/process`** (prima del turno LLM
esistente, che resta invariato per la conversazione libera):
1. Primo turno della sessione: `lookup_caller()` + `create_call()`,
   costruisce il saluto deterministico (non LLM) come da sezione sopra,
   salta dritto alla sintesi TTS di quel saluto.
2. Se ci sono più sedi e non ancora risolta: turno dedicato per chiedere
   quale, matching semplice del testo trascritto contro i nomi sede.
3. **Domande di verifica di routine** (nuove, da scrivere insieme
   all'utente quando si implementa - un elenco breve e specifico per tipo
   di problema, es. "ha già riavviato il modem, aspettando un minuto?",
   "la spia dell'ONT che colore fa?"): un piccolo elenco configurabile
   (lista in `gateway/app/config.py` o un JSON dedicato), poste una alla
   volta come turni dedicati (non LLM libero, per restare affidabili),
   raccogliendo le risposte nel transcript.
4. Chiusura: quando le domande di routine sono esaurite (o il cliente
   chiude prima), genera il riassunto riusando il router LLM già esistente
   (`LLM_ROUTER_URL`, stesso endpoint della conversazione) con un prompt
   dedicato ("riassumi in 2-3 frasi: problema, apparato, sede"), chiama
   `finalize_call()`, e pronuncia la frase di chiusura col numero ticket
   ricevuto.

La conversazione libera con l'LLM (system prompt tecnico già esistente)
resta il fallback per tutto ciò che non rientra in questi passi guidati -
non si tocca quella logica, si aggiunge la macchina a stati SOPRA.

## File coinvolti

- `zeniith-isp-panel`: `app/Http/Middleware/VerifyVoiceAiToken.php` (nuovo),
  `bootstrap/app.php`, `database/migrations/..._create_voice_calls_table.php`
  (nuova), `app/Models/VoiceCall.php` (nuovo),
  `app/Http/Controllers/Api/VoiceAssistantController.php` (nuovo),
  `app/Actions/CustomerHasActiveFault.php` (nuovo), `routes/api.php`,
  `resources/views/clients/show.blade.php`, `config/services.php`
  (voce `voice_ai`), test in `tests/Feature/VoiceAssistantApiTest.php`.
- `GUI-CHIAMATE`: `voice-api/voice_api.py`,
  `voice-api/gestionale_client.py` (nuovo), `gateway/app/config.py` (elenco
  domande di routine), `.env.example` (nuove variabili).
- Fuori da entrambi i repository: dialplan Asterisk/FreePBX (da modificare
  live con l'utente, accesso diretto alla configurazione reale) per passare
  `CALLERID(num)` a `/process`.

## Verifica

- Test PHPUnit per `VoiceAssistantController` (lookup con/senza match,
  cliente con più sedi, rilevazione guasto, finalize con e senza email
  cliente) - `php artisan test --filter=VoiceAssistantApiTest`.
- Test manuale end-to-end con una chiamata reale (o simulata via `curl` su
  `/process` con un file audio di prova) una volta collegato il dialplan:
  verificare saluto corretto, domanda sede se serve, ticket Zammad e
  ordine di lavoro creati, e che compaiano nella scheda cliente.

