# Studio architetturale della piattaforma Zeniith

## Stato del documento

Questo documento definisce la direzione architetturale proposta per i prossimi anni.
Non descrive un'implementazione immediata e non autorizza, da solo, la creazione di
migrazioni o nuove funzionalità.

La decisione principale è adottare un **modular monolith Laravel** con bounded context
chiari, servizi condivisi piccoli e integrazioni esplicite. Non viene introdotta oggi
un'architettura a microservizi.

## Verdetto

La visione di una piattaforma composta da moduli indipendenti è corretta, ma il termine
"Engine indipendenti" non deve significare servizi separati, database separati o API
interne fin dall'inizio.

Zeniith dovrebbe evolvere come:

```text
moduli separati logicamente
+ database condiviso inizialmente
+ servizi condivisi espliciti
+ eventi interni solo per fatti importanti
+ possibilità di estrarre un modulo in futuro
```

Questa scelta evita sia un monolite disordinato sia un sistema eccessivamente astratto
e prematuro.

## Bounded context della piattaforma

```text
Zeniith Platform
│
├── Customer Context
├── CRM Context
├── Site & Service Context
├── Monitoring Context
├── Business Insight Context
├── Ticketing Context
├── Work Order Context
├── Asset Context
├── Backup Context
├── Document Context
├── Knowledge Context
├── Communication Context
└── Platform Services
```

Ogni contesto deve avere responsabilità, servizi applicativi, policy, query e test
propri. Un modulo può utilizzare i servizi condivisi e i contratti pubblici degli altri
contesti, ma non deve accedere direttamente alle loro tabelle interne o alla loro
infrastruttura.

## Valutazione dell'architettura attuale

### Elementi già coerenti

Il progetto possiede già buone fondamenta:

- Laravel come piattaforma principale;
- modelli centrali per clienti, sedi, macchine e report;
- policy e permessi separati dalle viste;
- servizi applicativi per processi complessi;
- code e scheduler per processi asincroni e ricorrenti;
- storage privato per i file;
- Cartelle cliente;
- Business Insight separato dal rendering;
- indicatori strutturati nel database;
- workflow per i report;
- integrazioni esterne isolate in servizi dedicati.

### Accoppiamenti da ridurre

Restano alcuni punti da consolidare:

- `MonitoringReport` contiene ancora dati documentali e dati analitici;
- `BusinessInsightArchiver` conosce direttamente Cartelle e storage;
- `CustomerFolderItem` gestisce contemporaneamente cartelle, file, permessi e contenuto fisico;
- alcuni modelli storici usano ancora `html_path` e `pdf_path`;
- la tabella `documents` non è ancora il registro documentale principale;
- il concetto di documento è ancora fortemente subordinato al cliente;
- la scheda cliente è un ottimo hub di navigazione, ma non deve diventare il centro di tutte le dipendenze di dominio.

## Cliente: centro dell'interfaccia, non del dominio

La scheda cliente deve essere il principale punto operativo dell'utente. Da lì è
naturale raggiungere:

```text
Panoramica
CRM
Documenti
Business Insight
Monitoraggio
Ticket
Ordini di lavoro
Asset
Backup
Comunicazioni
Storico
```

Tuttavia il cliente non è il proprietario universale di tutte le entità:

- un manuale può essere globale;
- una procedura può appartenere all'azienda;
- un apparato può appartenere a una sede;
- una registrazione Voice AI può appartenere a una chiamata;
- un documento può riguardare più contesti.

`Customer` deve quindi essere uno dei principali contesti di collegamento, non la radice
obbligatoria di ogni modello.

## CRM

Il CRM deve essere un contesto della piattaforma, non il gestionale intero.

Responsabilità previste:

- clienti e contatti;
- opportunità;
- attività commerciali;
- agenda;
- comunicazioni commerciali;
- relazioni con i clienti.

Il CRM non deve incorporare logica di monitoraggio, ticketing, documenti o asset. Questi
contesti si collegano al cliente attraverso relazioni esplicite.

## Document Engine V1

La V1 deve rimanere piccola. Deve risolvere soltanto i problemi già reali:

1. separare il dominio dallo storage;
2. dare al documento un'identità stabile;
3. conservare il contenuto fuori dal database;
4. mantenere nel database indice e metadati;
5. permettere al Business Insight di archiviare e riaprire lo stesso documento ufficiale.

Non introdurre subito versioni universali, workflow generici, renditions o un sistema
event-driven completo.

### Componenti V1

```text
DocumentRepository
DocumentIdentity
DocumentRecord
DocumentPublicationService
StoredDocument
DocumentType
```

### `DocumentRepository`

Il dominio non deve conoscere `Storage`, `FilesystemAdapter` o percorsi locali.

La prima implementazione sarà un repository locale, ma l'interfaccia deve permettere in
futuro storage S3, MinIO, NAS o storage cifrato.

Il repository opera su un identificatore stabile e non su un path scelto dall'utente.

### Identità

Ogni documento ha un UUID indipendente da:

- cliente;
- cartella;
- nome;
- percorso;
- periodo;
- backend di storage.

Il percorso è una proprietà tecnica modificabile, non l'identità del documento.

### `DocumentRecord`

Il database conserva metadati come:

```text
document_uuid
document_type
owner/context
title
original_filename
storage_key
mime_type
size_bytes
sha256
status
engine_version
published_at
created_at
updated_at
```

Il database non contiene il contenuto HTML, PDF o ZIP del documento ufficiale.

### `DocumentPublicationService`

Business Insight non deve chiamare direttamente il repository. Deve usare un servizio
applicativo che:

1. riceve il report;
2. chiede al renderer l'HTML;
3. ottiene o crea l'identità documentale;
4. salva il contenuto tramite `DocumentRepository`;
5. calcola hash e dimensione;
6. aggiorna l'indice;
7. aggiorna gli indicatori e lo stato del report.

Il renderer produce il contenuto, il repository conserva il file, l'indice registra i
metadati e il report mantiene gli indicatori e il workflow specifici.

## Cartelle e documento logico

Le Cartelle cliente devono rimanere l'interfaccia di navigazione, ma non devono essere
l'identità del documento.

```text
Cartella = posizione nell'albero
Documento = entità logica
Storage = contenuto fisico
```

Nella V1 è accettabile collegare `DocumentRecord` a `CustomerFolderItem`, senza
riscrivere immediatamente il file manager. Occorre però evitare la duplicazione dei
metadati fisici: un solo componente deve essere proprietario di storage key, MIME,
dimensione e hash.

## Business Insight

Il Business Insight è il primo utilizzatore del Document Engine, non il modello su cui
costruire tutto il sistema.

Per il Business Insight mensile è ragionevole usare la chiave:

```text
customer_id + document_type + periodo
```

Per ogni cliente e periodo deve esistere un solo documento ufficiale corrente.
Una rigenerazione sostituisce il contenuto del documento esistente e aggiorna:

- hash;
- dimensione;
- motore di generazione;
- indicatori;
- data di pubblicazione.

Non deve creare file `v2`, `finale`, `copia` o nomi equivalenti.

Questa regola è adatta al Business Insight, ma non deve diventare una regola universale
per contratti, certificazioni o documenti firmati.

## Consistenza filesystem/database

Filesystem e database non condividono una transazione atomica. La pubblicazione deve
quindi essere idempotente e prevedere uno stato di errore.

Flusso minimo:

```text
1. indice pending
2. scrittura su file temporaneo
3. calcolo hash e dimensione
4. sostituzione atomica del contenuto ufficiale
5. indice published
```

In caso di errore:

```text
status = failed
error valorizzato
file temporaneo eliminato
```

In futuro potrà essere introdotto un outbox, ma nella V1 bastano operazioni atomiche,
retry e un controllo di riconciliazione.

## ZIP e distribuzione

Lo ZIP è un formato di distribuzione, non un documento ufficiale.

Flusso previsto:

```text
HTML ufficiale salvato
    ↓
HTML letto dal DocumentRepository
    ↓
ZIP temporaneo
    ↓
email
    ↓
eliminazione ZIP
```

Il file inviato deve essere letto dal repository ufficiale, per garantire che:

```text
documento archiviato = documento distribuito
```

Lo ZIP va conservato solo se in futuro diventerà una prova legale di distribuzione.

## Workflow

Nella V1 ogni dominio mantiene il proprio workflow.

Per Business Insight è sufficiente distinguere almeno:

```text
draft
published
failed
```

Lo stato di invio email resta separato e specifico del Business Insight.

Non introdurre subito un workflow universale: diventerebbe una piattaforma di
configurazione prima di avere due casi reali da confrontare.

## Versioni

Il versioning universale è rinviato.

La regola dipende dal tipo documentale:

```text
BusinessInsightMonthly
    documento corrente per periodo

Contract
    versioni potenzialmente immutabili

Certificate
    storico e validità temporale

TechnicalManual
    versione corrente e storico opzionale
```

Quando esisterà un secondo caso reale, si valuteranno `DocumentVersion`,
`DocumentRepresentation` e `DocumentPolicy`.

## Single Source of Truth

| Dato | Contesto proprietario |
|---|---|
| Cliente | Customer Context |
| Sede | Customer/Site Context |
| Apparato | Asset Context |
| Stato macchina | Monitoring Context |
| Indicatori Business Insight | Business Insight Context |
| File documento | Document Repository |
| Metadati documento | Document Context |
| Ticket | Ticketing Context |
| Attività tecnica | Work Order Context |
| Utenti e ruoli | Identity Context |
| Messaggi inviati | Communication Context |

Le copie derivate sono ammesse solo se dichiarate come cache, snapshot o read model e
non come fonte autonoma.

## Dashboard

Le dashboard non devono leggere HTML o PDF.

Devono utilizzare:

- indicatori strutturati;
- snapshot storici;
- aggregazioni;
- stato workflow;
- dati normalizzati.

Documento e indicatori dovrebbero poter essere associati allo stesso identificatore di
generazione, così da dimostrare che il documento e i numeri visualizzati provengono
dallo stesso snapshot.

## Permessi e sicurezza

Il sistema dovrà distinguere progressivamente:

```text
permessi globali
permessi di modulo
permessi sull'oggetto
permessi di contesto
```

Per i documenti servono inoltre:

- UUID fisici;
- nessun path derivato direttamente dall'input;
- download autorizzati dall'applicazione;
- controllo dell'appartenenza al contesto;
- limiti di dimensione;
- MIME validato;
- scansione antivirus per upload;
- audit di download, sostituzione e cancellazione;
- quote per cliente;
- protezione da HTML e SVG attivi.

## Ricerca

La cartella non deve essere l'unico indice.

La ricerca V1 deve partire dai metadati:

- tipo documento;
- cliente;
- sede;
- periodo;
- stato;
- autore;
- tag;
- scadenza;
- nome;
- hash.

Full-text search, OCR e indicizzazione del contenuto sono fasi successive.

## Lezioni dai progetti open source

Non viene copiato nessun prodotto. Vengono adottati solo pattern utili.

### Mayan EDMS

Da adottare in futuro:

- documento separato dal file;
- versioni quando necessarie;
- workflow espliciti;
- permessi atomici;
- API e automazioni.

Da rinviare:

- workflow generico configurabile;
- versioning universale;
- sistema DMS completo.

Riferimento: [Mayan EDMS Features](https://docs.mayan-edms.com/chapters/features.html).

### Paperless-ngx

Da adottare:

- separazione tra file, metadati, tag e permessi;
- permessi globali e object-level;
- workflow che applicano metadati e autorizzazioni.

Da semplificare:

- OCR;
- classificazione automatica;
- ricerca contenuto avanzata.

Riferimento: [Paperless-ngx Permissions](https://github.com/paperless-ngx/paperless-ngx/blob/dev/docs/usage.md).

### GLPI e iTop

Da adottare:

- collegamento tra asset, ticket, contratti e documenti;
- timeline;
- storico;
- profili;
- plugin in una fase futura.

Da evitare inizialmente:

- modello universalmente configurabile;
- schema completamente generico;
- plugin framework complesso.

Riferimento: [GLPI Documentation](https://help.glpi-project.org/documentation).

### Snipe-IT

Da adottare:

- modelli di dominio espliciti;
- policy applicate nel backend;
- gruppi di permessi;
- stati del ciclo di vita.

Riferimento: [Snipe-IT Architecture](https://snipe-it.readme.io/docs/architecture) e
[Snipe-IT Permissions](https://snipe-it.readme.io/docs/permissions).

### CRM open source

SuiteCRM, EspoCRM, ERPNext, Dolibarr e Odoo mostrano il valore di:

- entità modulari;
- attività collegate a più oggetti;
- comunicazioni e timeline;
- workflow applicativi;
- estensioni per modulo.

Zeniith deve però evitare di diventare un CRM commerciale generalista.

## Menu principale proposto

Il menu deve esprimere il lavoro dell'utente, non i dettagli tecnici degli Engine.

```text
Dashboard

Clienti
├── Elenco clienti
├── Mappa
└── Panoramica cliente

Operatività
├── Ticket
├── Ordini di lavoro
├── Monitoraggio
└── Alert

Documenti
├── Fascicoli clienti
├── Business Insight
├── Preventivi
├── Contratti
└── Documentazione tecnica

Asset e infrastruttura
├── Apparati
├── Licenze
├── Backup
├── Siti e servizi
└── Stato rete

Comunicazioni
├── Email
├── Voice AI
└── Notifiche

Conoscenza
├── Manuali
├── Procedure
└── Knowledge Base

Amministrazione
├── Utenti e ruoli
├── Permessi
├── Integrazioni
└── Impostazioni
```

## Rischi architetturali

### Modello Cliente troppo grande

Se ogni modulo aggiunge colonne e relazioni a `Customer`, il modello diventa un punto
di accoppiamento. Il modello cliente deve rimanere minimale, mentre le funzionalità
specifiche devono vivere nei rispettivi contesti.

### Dashboard accoppiata a tutti i moduli

Le dashboard non devono eseguire query profonde su tutti i contesti in tempo reale.
Usare query dedicate, snapshot e read model quando necessario.

### Permessi troppo generici

Un semplice `modulo.azione` non basta per documenti, cartelle, clienti, sedi, ticket e
asset. Servono livelli globali, di modulo, oggetto e contesto.

### Workflow prematuro

Prima mantenere workflow espliciti nei domini. Estrarre un workflow comune solo quando
due casi reali condividono davvero stati, transizioni e autorizzazioni.

### Eventi prematuri

Introdurre eventi solo per fatti importanti:

```text
DocumentPublished
BusinessInsightPublished
TicketClosed
WorkOrderCompleted
AssetAssigned
```

Non trasformare ogni aggiornamento di campo in un evento.

## Roadmap

### Fase 0 – Consolidamento

- mappare bounded context e proprietari dei dati;
- censire duplicazioni;
- definire dipendenze ammesse;
- separare servizi applicativi e infrastrutturali;
- stabilire convenzioni per policy, query ed eventi.

### Fase 1 – Document Engine minimo

- `DocumentRepository`;
- UUID documentale;
- `DocumentRecord`;
- pubblicazione Business Insight;
- hash e metadati;
- collegamento alle Cartelle;
- apertura del documento ufficiale;
- ZIP temporaneo;
- riconciliazione minima.

### Fase 2 – Secondo documento reale

Introdurre Preventivi o Contratti e verificare concretamente:

- elementi riutilizzabili;
- necessità di versioning;
- workflow comuni;
- policy documentali;
- rappresentazioni multiple.

### Fase 3 – Generalizzazione selettiva

Solo dopo la validazione di due casi:

- `DocumentVersion`;
- `DocumentRepresentation`;
- `DocumentPolicy`;
- eventi di dominio;
- audit documentale;
- ricerca avanzata.

### Fase 4 – Estrazione eventuale

Solo se richiesto da scala o operatività:

- storage remoto;
- worker separati;
- API pubbliche;
- read model dedicati;
- servizi indipendenti.

## Decisioni architetturali

1. Zeniith sarà un modular monolith con bounded context espliciti.
2. Il cliente sarà il principale hub dell'interfaccia, non il proprietario universale del dominio.
3. Documento logico, contenuto fisico e posizione nella cartella saranno concetti distinti.
4. Il dominio userà `DocumentRepository`, mai direttamente il filesystem.
5. Il database conterrà metadati, workflow, indici, indicatori e audit, non il contenuto ufficiale.
6. Business Insight sarà il primo utilizzatore del Document Engine.
7. Il versioning universale sarà rinviato finché un secondo caso reale non lo renderà necessario.
8. Ogni dominio manterrà inizialmente il proprio workflow.
9. Le astrazioni comuni verranno estratte da comportamenti realmente condivisi.
10. La semplicità operativa avrà priorità sull'anticipazione di esigenze future.

## Conclusione

La piattaforma Zeniith dovrebbe diventare:

```text
un modular monolith,
con bounded context chiari,
servizi condivisi piccoli,
un Document Engine minimo,
un repository astratto,
workflow specifici finché non emerge vera comunanza,
e generalizzazione solo dopo casi reali.
```

Questa impostazione mantiene modularità, basso accoppiamento, alta coesione, riuso e
una sola fonte di verità senza introdurre oggi una piattaforma eccessivamente complessa.
