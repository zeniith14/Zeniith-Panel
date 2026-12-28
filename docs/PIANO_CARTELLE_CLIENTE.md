# Cartelle cliente

## Stato

Modulo implementato. Ogni cliente dispone di una radice logica `Cartelle` nel
database e di uno spazio fisico privato in
`storage/app/private/customers/{id}/drive/`.

## Funzionamento

- Dalla scheda cliente, il pulsante **Cartelle** apre un file manager a griglia.
- Si possono creare sottocartelle, caricare file, scaricarli, rinominarli e
  spostarli nel cestino.
- Il nome mostrato rimane nel database; sul disco il file ha solo un UUID.
  In questo modo un nome inserito dall'utente non può diventare un percorso.
- I file non sono pubblici e vengono consegnati solo da una rotta autenticata,
  dopo il controllo dei permessi e dell'appartenenza al cliente.
- Sono ammessi documenti, fogli di calcolo, presentazioni, immagini, testo e
  archivi ZIP fino a 100 MB.

## Permessi

All'inizio entra soltanto `root`. Root può assegnare sulla radice o su qualsiasi
elemento uno dei livelli seguenti a una persona o a un ruolo:

| Livello | Effetto |
|---|---|
| Eredita | Usa la regola della cartella superiore |
| Blocca | Nega esplicitamente l'accesso a quel ramo |
| Visualizza | Apre cartelle e scarica file |
| Modifica | Visualizza, crea, carica e rinomina |
| Gestisce | Include cestino, eliminazione e gestione degli accessi |

La regola più vicina all'elemento prevale su quella ereditata. A parità di
livello gerarchico, un permesso personale prevale su quello del ruolo. Il
profilo fisso `root` mantiene sempre accesso completo tramite il bypass globale
del gestionale.

## Cestino

Lo spostamento nel cestino coinvolge ricorsivamente tutto il ramo senza
cancellare subito i file fisici. È possibile ripristinare il ramo, purché nella
destinazione non esista già un elemento con lo stesso nome. Il comando
`customer-folders:purge-trash --days=30`, eseguito ogni giorno dallo scheduler,
elimina definitivamente gli elementi scaduti e i file fisici associati.

## Struttura tecnica

- `customer_folder_items`: albero di cartelle e file, metadati, autore e
  cancellazione logica.
- `customer_folder_permissions`: assegnazioni a utenti o ruoli.
- `CustomerFolderManager`: creazione, rinomina, cestino, ripristino e
  cancellazione ricorsiva.
- `FolderPermissionResolver`: eredità e precedenza dei permessi.
- `CustomerDriveDisk`: disco Laravel privato confinato al singolo cliente.
- `CustomerFolderItemPolicy`: autorizzazioni usate da controller e viste.

La migrazione crea automaticamente la radice logica per i clienti già
esistenti; `CustomerObserver` la crea per i nuovi clienti.

## Sicurezza e vincoli verificati

- Un ID appartenente a un altro cliente restituisce `404`.
- Cartelle e file con lo stesso nome non possono convivere nello stesso punto,
  senza distinzione tra maiuscole e minuscole.
- Il permesso `Blocca` interrompe l'eredità.
- Un errore database dopo l'upload rimuove il file fisico appena scritto.
- Un aggiornamento permessi non valido non cancella le regole già salvate.
- La radice non può essere rinominata o eliminata.

I test principali sono in `tests/Feature/CustomerFolderControllerTest.php` e
`tests/Unit/FolderPermissionResolverTest.php`.
