<?php

namespace Tests;

use App\Http\Middleware\EnsureAppIsInstalled;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Queue;

abstract class TestCase extends BaseTestCase
{
    /**
     * Senza una scelta salvata i plugin facoltativi sono spenti: i test ne
     * scrivono una con tutti attivi, prima che l'applicazione si avvii.
     */
    public function createApplication(): Application
    {
        $file = dirname(__DIR__).'/'.getenv('PANEL_PLUGINS_FILE');

        if (! is_file($file)) {
            $packages = array_map(
                fn (string $path): string => json_decode((string) file_get_contents($path.'/composer.json'), true)['name'],
                glob(dirname(__DIR__).'/packages/*', GLOB_ONLYDIR),
            );
            is_dir(dirname($file)) || mkdir(dirname($file), 0o777, true);
            file_put_contents($file, json_encode(['enabled' => $packages]));
        }

        return parent::createApplication();
    }

    protected function setUp(): void
    {
        parent::setUp();

        // I test partono da un'app già installata: senza un utente root il
        // middleware rimanderebbe ogni richiesta a /install. Il cancello vero
        // è verificato in InstallControllerTest, che lo riattiva.
        $this->withoutMiddleware(EnsureAppIsInstalled::class);

        // Rete di sicurezza globale: nessun job in coda deve mai partire
        // davvero durante i test (es. GeocodeCustomerSiteJob, dispatchato
        // automaticamente da CustomerSiteObserver ogni volta che si crea una
        // CustomerSite con un indirizzo - anche solo quello finto di un
        // factory). Senza questo, un test che crea una sede finirebbe per
        // fare una vera chiamata HTTP a Nominatim/ArcGIS ad ogni run: lento,
        // fragile, e rischia un ban dell'IP per troppe richieste (Nominatim
        // limita a 1 req/sec). Un test che vuole verificare un job dispatchato
        // può comunque usare Queue::assertPushed(...) come al solito.
        //
        // Eccezione, 14/09/2026: UpdateMonthlyMonitoringReportJob (accodato
        // da MachineReportObserver per non far dipendere lo scaricamento
        // report dal proxy relay da Zabbix, vedi il commento esteso lì) fa
        // solo chiamate HTTP verso Zabbix, già SEMPRE mockate con
        // Http::fake() in ogni test che le esercita - nessun rischio di
        // chiamate reali o ban IP come per GeocodeCustomerSiteJob. Escluso
        // dal fake globale: con QUEUE_CONNECTION=sync (vedi phpunit.xml)
        // gira comunque subito, esattamente come faceva prima che questa
        // logica passasse da una chiamata diretta a un job - altrimenti
        // decine di test che verificano il contenuto del Business Insight
        // (creato proprio da questo job) smettono di funzionare, perché
        // Queue::fake() intercetta il job senza mai eseguirlo davvero.
        //
        // RegenerateMonitoringReportJob (16/09/2026, "Rigenera dai dati più
        // recenti" spostato in coda per il timeout 504) - stesso identico
        // motivo: nessuna chiamata esterna rischiosa (usa la stessa
        // UpdateMonthlyMonitoringReport::regenerate() già escluso sopra,
        // Zabbix già mockato), e i test che verificano il pulsante manuale
        // si aspettano il risultato SUBITO dopo la richiesta HTTP.
        $jobsToRunSynchronously = array_values(array_filter([
            'App\\Jobs\\UpdateMonthlyMonitoringReportJob',
            'App\\Jobs\\RegenerateMonitoringReportJob',
        ], class_exists(...)));

        Queue::fake()->except($jobsToRunSynchronously);

        // I permessi (clients.view, work_orders.create, ecc. - vedi
        // App\Support\PermissionCatalog) devono esistere nel DB di test
        // prima che un test possa fare $user->givePermissionTo('...') o
        // assegnare un'azione con quei permessi. Solo se il test usa
        // RefreshDatabase (quindi ha davvero uno schema migrato con cui
        // lavorare) - un test che non lo usa (raro, vedi ExampleTest) non
        // ha nessuna tabella su cui seedare.
        if (in_array(RefreshDatabase::class, class_uses_recursive($this), true)) {
            $this->seed(PermissionSeeder::class);
        }
    }

    /**
     * Coppia di socket collegati: Windows supporta solo INET, Linux solo UNIX.
     *
     * @return array{0: resource, 1: resource}
     */
    protected function socketPair(): array
    {
        return stream_socket_pair(PHP_OS_FAMILY === 'Windows' ? STREAM_PF_INET : STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
    }
}
