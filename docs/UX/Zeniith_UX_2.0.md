# Zeniith UX 2.0

## Documento di progettazione dell'esperienza utente

**Stato:** proposta progettuale, non ancora implementata  
**Ambito:** intera piattaforma Zeniith  
**Obiettivo:** definire la guida UX ufficiale per la futura evoluzione dell'interfaccia.

---

## 1. Visione

Zeniith UX 2.0 trasforma il gestionale da insieme di pagine amministrative a piattaforma operativa per tecnici, responsabili e clienti.

L'interfaccia deve essere:

- pulita;
- veloce;
- coerente;
- leggibile a colpo d'occhio senza sovraccarico informativo;
- orientata alle decisioni e alle azioni;
- responsive su desktop e tablet;
- costruita su componenti riutilizzabili.

La UX non deve essere un semplice restyling. Deve definire un modo uniforme di lavorare in ogni modulo.

## 2. Principi di progettazione

### 2.1 Chiarezza prima della densità

Mostrare prima lo stato e l'azione principale. I dettagli tecnici devono essere disponibili senza occupare il primo livello della pagina.

### 2.2 Una pagina, uno scopo principale

Ogni workspace deve avere una responsabilità primaria riconoscibile. Le operazioni secondarie devono essere raggruppate in menu contestuali, drawer o sezioni collassabili.

### 2.3 Riduzione dei click

Le operazioni frequenti devono essere raggiungibili dalla toolbar o dal contesto dell'elemento, senza navigazioni inutili.

### 2.4 Stato sempre visibile

Workflow, salute, errori e attività recenti devono essere rappresentati con badge, colori e indicatori coerenti.

### 2.5 Progressive disclosure

Il primo livello mostra il necessario. Il dettaglio viene aperto solo quando serve, tramite espansione, drawer, modal o pagina dedicata.

### 2.6 Feedback immediato

Ogni operazione deve comunicare chiaramente:

- caricamento;
- successo;
- errore;
- operazione in corso;
- conseguenza dell'azione.

### 2.7 Accessibilità e tastiera

Contrasto, focus, label, tooltip e navigazione da tastiera devono essere considerati parte del componente, non aggiunte successive.

### 2.8 Coerenza prima dell'originalità

Un componente già esistente deve essere riutilizzato invece di introdurre una variante locale.

## 3. Utenti e contesti

### Tecnico Zeniith

Ha bisogno di velocità, stato operativo, errori, azioni rapide e dati tecnici.

### Responsabile

Ha bisogno di riepiloghi, KPI, trend, priorità e attività da approvare.

### Cliente

Ha bisogno di documenti, stato dei servizi, comunicazioni e informazioni comprensibili.

### Amministratore

Ha bisogno di configurazioni, permessi, audit e gestione globale della piattaforma.

La stessa informazione può avere livelli di dettaglio diversi in base al ruolo, senza duplicare il dominio.

## 4. Architettura visiva comune

Ogni pagina applicativa deve seguire, quando applicabile, questa gerarchia:

```text
Navigation shell
    ↓
Breadcrumb / contesto
    ↓
Page header
    ↓
Toolbar e quick actions
    ↓
Riepilogo / KPI / stato
    ↓
Workspace principale
    ↓
Azioni secondarie e storico
```

### Page header

Contiene:

- titolo breve;
- descrizione opzionale;
- stato principale;
- azione primaria;
- eventuale breadcrumb.

### Toolbar

Contiene ricerca, filtri, ordinamento, vista e azioni contestuali. Deve evitare di diventare una barra di pulsanti indistinti.

### Workspace

È l'area principale della pagina: tabella, dettaglio, documento, dashboard o editor.

### Storico

Mostra attività e cambiamenti ordinati cronologicamente, senza confonderli con le azioni operative correnti.

## 5. Design System

Il Design System sarà la fonte comune per stile, comportamento e accessibilità.

### Fondazioni

- palette colori semantica;
- tipografia;
- spaziatura;
- raggi dei bordi;
- ombre;
- griglie e breakpoint;
- focus ring;
- transizioni;
- icone;
- z-index e livelli overlay.

I colori devono rappresentare significati coerenti:

| Stato | Significato |
|---|---|
| Verde | operativo, completato, positivo |
| Giallo | attenzione, scadenza vicina, stato intermedio |
| Arancione | attenzione elevata, azione consigliata |
| Rosso | errore, criticità, blocco |
| Blu | informazione, azione primaria, elemento attivo |
| Grigio | neutro, inattivo, informazione secondaria |

Il colore non deve essere l'unico modo per comunicare lo stato: deve essere accompagnato da icona, testo breve o attributi accessibili.

## 6. Componenti comuni

### Azioni

- Button primario;
- Button secondario;
- Button distruttivo;
- Icon Button;
- menu contestuale;
- quick action;
- split button quando esistono un'azione primaria e alternative correlate.

### Informazione

- Card;
- KPI Card;
- Badge;
- Status indicator;
- Alert;
- Callout;
- Tooltip;
- Empty state;
- Skeleton loading;
- Toast.

### Navigazione

- Sidebar;
- Breadcrumb;
- Tabs;
- Stepper;
- Pagination;
- Command Palette futura;
- ricerca globale.

### Contenuto

- Data table;
- filtri;
- timeline;
- drawer laterale;
- modal;
- wizard;
- grafici;
- dettagli espandibili;
- file card;
- document viewer.

Ogni componente dovrà avere varianti limitate e documentate. Le varianti locali devono essere evitate.

## 7. Layout e responsive

### Desktop

Sidebar persistente, workspace ampio, toolbar completa e pannelli laterali opzionali.

### Tablet

Sidebar comprimibile, toolbar adattiva, tabelle con colonne prioritarie e drawer a larghezza ridotta.

### Mobile futuro

Non è il target primario, ma ogni nuova pagina deve evitare dipendenze da layout esclusivamente desktop.

Regole:

- nessun contenuto essenziale deve dipendere dall'hover;
- le tabelle devono avere una vista compatta o a card;
- le azioni principali devono restare sempre raggiungibili;
- i drawer devono diventare pannelli a tutta larghezza;
- i grafici devono ridimensionarsi senza perdita di leggibilità.

## 8. Navigazione

### Sidebar

La sidebar rappresenta le aree principali della piattaforma, non ogni singola azione.

Possibili aree:

- Home;
- Clienti;
- Monitoraggio;
- Documenti;
- Analytics;
- Ticket;
- Asset;
- Amministrazione.

Le voci devono mostrare badge solo quando rappresentano una situazione da gestire, non come semplice decorazione.

### Breadcrumb

Indica il contesto gerarchico e consente di tornare rapidamente al livello precedente.

### Ricerca

La ricerca locale deve essere presente nelle liste. Una futura ricerca globale potrà unificare clienti, apparati, documenti, ticket e report.

### Command Palette

È una capacità futura, non un prerequisito iniziale. Dovrà consentire azioni rapide, navigazione e ricerca senza duplicare i permessi già esistenti.

## 9. Regole di comportamento delle pagine

Ogni pagina deve definire esplicitamente:

- stato iniziale;
- stato di caricamento;
- stato vuoto;
- stato con dati;
- stato di errore;
- azione primaria;
- azioni distruttive e relativa conferma;
- feedback dopo il salvataggio;
- comportamento dopo una modifica.

### Empty state

Deve spiegare cosa manca e, quando possibile, offrire l'azione per iniziare. Non deve essere usato per mascherare errori o dati non caricati.

### Error state

Deve mostrare un messaggio comprensibile, mantenere il contesto e offrire un'azione di recupero quando possibile.

### Conferme

La conferma è necessaria per azioni distruttive o irreversibili. Non deve essere richiesta per ogni salvataggio ordinario.

## 10. Business Insight nella UX 2.0

La pagina gestionale del report e il documento devono essere separati.

### Workspace gestionale

La pagina deve gestire:

- stato;
- workflow;
- KPI;
- snapshot e analytics;
- azioni di approvazione, invio e rigenerazione;
- collegamento al documento ufficiale.

L'azione principale sarà:

```text
Apri Business Insight
```

Il documento non deve essere incorporato nella pagina gestionale.

### Documento Business Insight V2

Il documento HTML ufficiale archiviato nel Repository potrà evolvere con:

1. Hero iniziale;
2. Executive Dashboard;
3. KPI principali;
4. Executive Summary;
5. Monthly Comparison;
6. Historical Trend;
7. storytelling dei cambiamenti;
8. azioni consigliate;
9. dettagli tecnici progressivi;
10. tutorial contestuali;
11. navigazione interna;
12. animazioni leggere e rispettose della stampa.

Il documento rimane autosufficiente e stampabile. Le animazioni non devono compromettere stampa, accessibilità o leggibilità offline.

## 11. Tutorial e onboarding

Il sistema tutorial deve essere un servizio UX comune, non una logica duplicata per pagina.

Funzionalità previste:

- walkthrough iniziale;
- spotlight su un elemento;
- tooltip contestuali;
- suggerimenti non invasivi;
- stato di completamento per utente e modulo;
- possibilità di riaprire l'aiuto;
- rispetto dei permessi e del ruolo.

Un tutorial non deve bloccare il lavoro e non deve comparire nuovamente dopo essere stato completato, salvo richiesta esplicita.

## 12. Iconografia e microcopy

Le icone devono avere significato stabile in tutta la piattaforma.

Regole:

- ogni Icon Button deve avere tooltip e label accessibile;
- non usare icone ambigue per azioni distruttive;
- il testo deve essere breve e orientato all'azione;
- evitare titoli generici come “Gestione” quando è possibile specificare l'azione;
- evitare il linguaggio tecnico rivolto al cliente finale;
- usare la stessa terminologia in sidebar, breadcrumb, pagine e documenti.

## 13. Stati e feedback

Ogni operazione asincrona deve avere:

```text
idle → loading → success/error
```

I feedback devono essere coerenti:

- toast per successo non bloccante;
- alert per problema che richiede attenzione;
- modal solo per decisioni o conferme;
- skeleton per caricamenti strutturali;
- badge per stato persistente.

## 14. Roadmap di migrazione

### Fase 0 — Fondazioni

- approvare questo documento;
- inventariare pagine, layout e varianti esistenti;
- definire palette, tipografia, spaziatura e icone;
- mappare i componenti duplicati.

### Fase 1 — Shell applicativa

- nuovo layout principale;
- sidebar;
- header;
- breadcrumb;
- sistema di notifiche;
- responsive base.

### Fase 2 — Componenti fondamentali

- button;
- badge;
- card;
- KPI card;
- alert;
- table;
- modal;
- drawer;
- tabs;
- empty/error/loading state.

### Fase 3 — Pagine operative

Migrare una pagina alla volta, iniziando da quelle più utilizzate dai tecnici:

1. elenco clienti;
2. dettaglio cliente;
3. monitoraggio;
4. documenti;
5. ticket;
6. asset;
7. amministrazione.

Ogni migrazione deve mantenere funzionalità, permessi e URL salvo decisione esplicita.

### Fase 4 — Business Insight V2

- separazione workspace/documento;
- nuova hero;
- KPI e storytelling;
- trend e confronti;
- navigazione interna;
- stampa e visualizzazione offline;
- tutorial contestuali.

### Fase 5 — Dashboard e Command Palette

- widget condivisi;
- dashboard configurabile;
- ricerca globale;
- quick actions;
- Command Palette.

## 15. Regole di migrazione

Ogni pagina migrata deve:

- riutilizzare il Design System;
- non introdurre CSS locale non documentato;
- mantenere i permessi esistenti;
- mantenere stati e validazioni esistenti;
- includere loading, empty ed error state;
- avere test di comportamento;
- essere verificata su desktop e tablet;
- essere confrontata con la pagina precedente per evitare regressioni.

Non è necessario migrare tutto in una singola release. Il vecchio e il nuovo layout potranno convivere temporaneamente se la navigazione rimane coerente.

## 16. Fuori ambito iniziale

Non fanno parte della prima implementazione:

- riscrittura del backend;
- modifica del Document Engine;
- modifica del Repository Documentale;
- sostituzione del workflow;
- microfrontend;
- microservizi;
- nuova libreria grafica introdotta senza valutazione;
- Command Palette obbligatoria;
- mobile-first completo.

## 17. Criteri di approvazione UX

Una pagina è conforme alla UX 2.0 quando:

- lo scopo è comprensibile immediatamente;
- l'azione primaria è evidente;
- il layout segue la struttura comune;
- gli stati di caricamento, errore e vuoto sono definiti;
- utilizza componenti del Design System;
- mantiene permessi e workflow;
- è usabile da tastiera;
- è leggibile su desktop e tablet;
- non duplica componenti o terminologia;
- è verificata con utenti tecnici reali.

## 18. Relazione con l'architettura applicativa

UX 2.0 è un livello di presentazione. Non deve contaminare:

- Document Engine;
- Repository Documentale;
- Analytics Engine;
- workflow di dominio;
- API.

Il Business Insight V2 consumerà dati e documenti già prodotti dagli strati sottostanti. La nuova UX potrà cambiare layout e interazioni senza cambiare la Single Source of Truth documentale.

## Conclusione

Zeniith UX 2.0 definisce una piattaforma coerente, modulare e orientata al lavoro quotidiano.

Il percorso consigliato è progressivo:

```text
Design System
    ↓
Application Shell
    ↓
Componenti comuni
    ↓
Pagine operative
    ↓
Business Insight V2
    ↓
Dashboard e Command Palette
```

Nessuna implementazione deve iniziare prima dell'approvazione di questa guida e della definizione delle fondazioni visive condivise.
