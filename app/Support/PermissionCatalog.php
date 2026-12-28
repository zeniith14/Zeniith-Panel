<?php

namespace App\Support;

/**
 * Elenco centrale di tutti i moduli/pagine dell'app e delle azioni possibili
 * su ognuno (vedere/creare/modificare/eliminare) - solo quelle che
 * corrispondono a funzionalità realmente esistenti nel gestionale, non
 * caselle decorative.
 *
 * Ogni permesso spatie/laravel-permission viene chiamato "{modulo}.{azione}"
 * (es. "clients.create"). Usato sia dal seeder (PermissionSeeder) sia dalla
 * UI di creazione/modifica di una "azione" (ruolo) in Gestione utenti, così
 * i due posti non possono mai andare fuori sincrono.
 */
class PermissionCatalog
{
    /**
     * @return array<string, array{label: string, actions: array<string, string>}>
     */
    public static function modules(): array
    {
        return [
            'leads' => [
                'label' => 'Pipeline commerciale (lead)',
                'actions' => [
                    'view' => 'Vedere la pipeline',
                    'create' => 'Creare lead',
                    'edit' => 'Modificare, cambiare stadio e aggiungere note',
                    'convert' => 'Convertire un lead in cliente',
                    'delete' => 'Eliminare (solo se non ancora convertito)',
                ],
            ],
            'analytics' => [
                'label' => 'Dashboard analitica',
                'actions' => ['view' => 'Vedere'],
            ],
            'billing' => [
                'label' => 'Fatturazione (tracking interno)',
                'actions' => [
                    'view' => 'Vedere lo scadenziario',
                    'create' => 'Creare fatture',
                    'edit' => 'Registrare pagamenti e annullare fatture',
                    'delete' => 'Eliminare (solo senza pagamenti registrati)',
                ],
            ],
            'clients' => [
                'label' => 'Clienti',
                'actions' => ['view' => 'Vedere', 'create' => 'Creare', 'edit' => 'Modificare'],
            ],
            'clients_credentials' => [
                'label' => 'Credenziali PPPoE/IP (scheda cliente)',
                'actions' => ['view' => 'Vedere'],
            ],
            'services' => [
                'label' => 'Servizi cliente e provisioning',
                'actions' => [
                    'view' => 'Vedere servizi e stato provisioning',
                    'manage' => 'Creare, modificare e cambiare stato servizi',
                    'credentials_view' => 'Vedere credenziali PPPoE',
                    'credentials_manage' => 'Ruotare credenziali PPPoE',
                ],
            ],
            'work_orders' => [
                'label' => 'Ordini di lavoro',
                // Volutamente 4 azioni distinte invece di un generico "modificare":
                // "assegnare" (creare/riassegnare tecnico, data, sede) è una
                // decisione da PM/coordinatore, "spostare" (pianificato/in
                // corso/annullato) è operativo, "completare" è la conferma che il
                // lavoro è davvero finito - tre ruoli diversi possono avere
                // esattamente una di queste senza le altre due (es. un PM che
                // assegna interventi ma non li segna mai completato lui stesso).
                'actions' => [
                    'view' => 'Vedere',
                    'assign' => 'Creare e assegnare (tecnico, data, sede)',
                    'move_status' => 'Spostare tra pianificato/in corso/annullato',
                    'complete' => 'Segnare come completato',
                    'delete' => 'Eliminare (solo senza ticket o con ticket annullato)',
                ],
            ],
            'tickets' => [
                'label' => 'Ticket assistenza',
                'actions' => [
                    'view' => 'Vedere',
                    'create' => 'Aprire',
                    'update' => 'Cambiare stato, priorità e assegnazione',
                    'reply' => 'Aggiungere risposte e note',
                ],
            ],
            'intervention_reports' => [
                'label' => 'Rapporti di intervento',
                'actions' => ['create' => 'Compilare'],
            ],
            'assets' => [
                'label' => 'Apparati (magazzino)',
                'actions' => ['view' => 'Vedere'],
            ],
            'danea' => [
                'label' => 'Fatturazione (Danea)',
                'actions' => ['view' => 'Vedere'],
            ],
            'network_status' => [
                'label' => 'Network Status',
                'actions' => ['view' => 'Vedere'],
            ],
            'diagnostics' => [
                'label' => 'Diagnostica di rete',
                'actions' => ['view' => 'Vedere'],
            ],
            'monitoring_reports' => [
                'label' => 'Monitoraggio, sicurezza e report cliente',
                'actions' => [
                    'view' => 'Vedere report e dati di monitoraggio',
                    // "Preparare", non più "Modificare": il Business
                    // Insight è generato interamente dal motore, nessuna
                    // modifica manuale del contenuto (separazione
                    // dall'Editor Documentale, 10/09/2026).
                    'edit' => 'Preparare i report',
                    'approve' => 'Approvare i report',
                    'send' => 'Inviare i report',
                    'delete' => 'Eliminare o rigenerare i report',
                ],
            ],
            'alerts' => [
                'label' => 'Alert cliente',
                'actions' => [
                    'view' => 'Vedere gli alert',
                    'create_work_order' => 'Trasformare alert in attività',
                ],
            ],
            'map' => [
                'label' => 'Mappa clienti',
                'actions' => ['view' => 'Vedere'],
            ],
            'site_positions' => [
                'label' => 'Impostazioni: posizioni sedi',
                'actions' => ['view' => 'Vedere', 'edit' => 'Modificare'],
            ],
            'infrastructure' => [
                'label' => 'Infrastruttura Zeniith',
                'actions' => ['view' => 'Vedere', 'edit' => 'Gestire nodi, POP e rack'],
            ],
            'ip_inventory' => [
                'label' => 'Infrastruttura: IP pubblici e subnet',
                'actions' => ['view' => 'Vedere', 'edit' => 'Gestire blocchi, subnet e indirizzi'],
            ],
            'freeradius_settings' => [
                'label' => 'Impostazioni: integrazione FreeRADIUS',
                'actions' => ['view' => 'Vedere', 'edit' => 'Modificare', 'delete' => 'Eliminare'],
            ],
        ];
    }

    /**
     * Tutti i nomi di permesso "modulo.azione" in un unico elenco piatto,
     * nell'ordine in cui vanno creati da PermissionSeeder.
     *
     * @return array<int, string>
     */
    public static function allPermissionNames(): array
    {
        $names = [];

        foreach (self::modules() as $module => $config) {
            foreach (array_keys($config['actions']) as $action) {
                $names[] = "{$module}.{$action}";
            }
        }

        return $names;
    }
}
