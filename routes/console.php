<?php

use App\Jobs\SyncZabbixAlertsJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Rete di sicurezza per la geolocalizzazione delle sedi: le nuove sedi
// vengono già geolocalizzate automaticamente in tempo reale (vedi
// CustomerSiteObserver + GeocodeCustomerSiteJob); questo passaggio
// giornaliero recupera solo i casi rimasti indietro (es. la coda era ferma
// nel momento del salvataggio, o il servizio di geocoding era irraggiungibile).
// NOTA: perché lo scheduler giri davvero serve un processo che lo faccia
// scattare - nel setup Docker di questo progetto è il container
// "scheduler" (php artisan schedule:work, vedi docker-compose.yml), non un
// cron di sistema.
Schedule::command('customers:geocode-sites')->daily();

// Allarmi Zabbix: i problemi attivi vengono copiati in system_alerts in background,
// cosi' dashboard e mappa restano istantanee ma sempre aggiornate.
Schedule::job(new SyncZabbixAlertsJob)->everyTwoMinutes()->name('sync-zabbix-alerts')->withoutOverlapping();

// Rete di sicurezza per il webhook di Zammad: recupera i ticket modificati
// mentre il webhook non arrivava.
Schedule::command('zammad:sync-work-orders')->everyFiveMinutes()->withoutOverlapping();

// I documenti cliente rimangono recuperabili per 30 giorni; trascorso il
// periodo, vengono rimossi anche i file fisici privati associati.
Schedule::command('customer-folders:purge-trash --days=30')->daily()->withoutOverlapping();
