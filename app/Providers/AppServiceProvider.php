<?php

namespace App\Providers;

use App\Contracts\NetworkDeviceProbe;
use App\Contracts\PriceResolver;
use App\Enums\SequenceReset;
use App\Models\CatalogItem;
use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\Document;
use App\Models\User;
use App\Models\WorkOrder;
use App\Observers\CustomerObserver;
use App\Observers\CustomerSiteObserver;
use App\Services\Network\RouterosApiProbe;
use App\Support\CustomerExtensions\CustomerExtensionRegistry;
use App\Support\CustomerRecord\CustomerRecordRegistry;
use App\Support\CustomerRecord\Sources\CustomerDataSource;
use App\Support\CustomerRecord\Sources\DocumentsSource;
use App\Support\CustomerRecord\Sources\WorkOrdersSource;
use App\Support\Documents\CoreLinkTarget;
use App\Support\Documents\DocumentLinkRegistry;
use App\Support\Documents\DocumentVersionActions;
use App\Support\Plugins\HoldJobsOfDisabledPlugins;
use App\Support\Pricing\BasePriceResolver;
use App\Support\Sequences\SequenceDefinition;
use App\Support\Sequences\SequenceRegistry;
use Carbon\CarbonInterface;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Connection;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use PDO;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(NetworkDeviceProbe::class, RouterosApiProbe::class);

        // Scheda cliente: le fonti del core. I plugin aggiungono le proprie
        // dal loro provider, con la stessa register().
        $this->app->singleton(CustomerRecordRegistry::class);
        $this->app->afterResolving(CustomerRecordRegistry::class, function (CustomerRecordRegistry $registry): void {
            $registry->register(CustomerDataSource::class);
            $registry->register(WorkOrdersSource::class);
            $registry->register(DocumentsSource::class);
        });

        // Campi, colonne e ricerche dei clienti aggiunti dai plugin.
        $this->app->singleton(CustomerExtensionRegistry::class);

        // Azioni dei plugin accanto alle versioni dei documenti.
        $this->app->singleton(DocumentVersionActions::class);

        // A cosa si può collegare un documento; i plugin aggiungono i propri.
        $this->app->singleton(DocumentLinkRegistry::class);
        $this->app->afterResolving(DocumentLinkRegistry::class, function (DocumentLinkRegistry $registry): void {
            $registry->register(new CoreLinkTarget('customer', 'Cliente', 'code',
                fn () => Customer::query(),
                fn (Customer $customer): array => ['title' => "{$customer->code} {$customer->name}", 'url' => route('clients.show', $customer), 'customer_id' => $customer->id]));
            $registry->register(new CoreLinkTarget('work_order', 'Ordine di lavoro', 'code',
                fn () => WorkOrder::query(),
                fn (WorkOrder $order): array => ['title' => "{$order->code} {$order->title}", 'url' => route('work-orders.show', $order), 'customer_id' => $order->customerSite?->customer_id]));
            $registry->register(new CoreLinkTarget('contract', 'Contratto', 'number',
                fn () => Document::query()->where('type', 'contract'),
                fn (Document $contract): array => ['title' => "{$contract->number} {$contract->title}", 'url' => route('documents.show', $contract), 'customer_id' => $contract->customer_id]));
        });

        // Numerazioni del core; i plugin aggiungono le proprie dal loro provider.
        $this->app->singleton(SequenceRegistry::class);
        $this->app->afterResolving(SequenceRegistry::class, function (SequenceRegistry $registry): void {
            $registry->register(new SequenceDefinition(
                key: 'customer',
                label: 'Clienti',
                description: 'Il codice si può cambiare a mano nella scheda del cliente.',
                model: Customer::class,
                column: 'code',
                prefix: 'CLI',
                format: '{PREFIX}-{SEQ}',
                digits: 5,
                reset: SequenceReset::Never,
            ));
            $registry->register(new SequenceDefinition(
                key: 'catalog_item',
                label: 'Catalogo (SKU)',
                description: 'Assegnato alle voci create senza uno SKU scritto a mano.',
                model: CatalogItem::class,
                column: 'sku',
                prefix: 'ART',
                format: '{PREFIX}-{SEQ}',
                digits: 5,
                reset: SequenceReset::Never,
            ));
            $registry->register(new SequenceDefinition(
                key: 'quote',
                label: 'Preventivi',
                description: 'Il numero si può cambiare a mano finché il preventivo non è inviato al cliente o usato per un contratto.',
                model: Document::class,
                column: 'number',
                prefix: 'PRV',
            ));
            $registry->register(new SequenceDefinition(
                key: 'contract',
                label: 'Contratti',
                description: 'Numero assegnato al primo PDF del contratto, uguale in tutte le versioni.',
                model: Document::class,
                column: 'number',
                prefix: 'CTR',
                isEditable: false,
            ));
            $registry->register(new SequenceDefinition(
                key: 'order',
                label: 'Ordini di acquisto',
                description: 'Numero assegnato quando si genera l’ordine.',
                model: Document::class,
                column: 'number',
                prefix: 'ORD',
                isEditable: false,
            ));
            $registry->register(new SequenceDefinition(
                key: 'work_order',
                label: 'Ordini di lavoro',
                description: 'Il codice si può cambiare a mano modificando l’ordine.',
                model: WorkOrder::class,
                column: 'code',
                prefix: 'WO',
            ));
        });

        // Prezzi delle righe: il plugin Vendite sostituisce questo legame.
        $this->app->bindIf(PriceResolver::class, BasePriceResolver::class);

        // I binding di NasSessionReader/NasTrafficReader/PingRunner sono
        // registrati dal plugin isp-provisioning (IspProvisioningServiceProvider),
        // se installato.
    }

    public function boot(): void
    {
        // Solo per la visualizzazione: restituisce una copia nel fuso di
        // app.display_timezone, il valore salvato resta in UTC.
        Carbon::macro('toDisplayTimezone', function (): CarbonInterface {
            return self::this()->copy()->setTimezone(config('app.display_timezone'));
        });

        DB::extend('firebird', function ($config, $name) {
            $dsn = "firebird:dbname={$config['database']};charset={$config['charset']}";
            $pdo = new PDO($dsn, $config['username'], $config['password']);

            return new Connection($pdo, $config['database'], $config['prefix'], $config);
        });

        // Geolocalizza automaticamente le sedi cliente appena create o con
        // indirizzo modificato - vedi CustomerSiteObserver.
        CustomerSite::observe(CustomerSiteObserver::class);

        // Prepara la cartella documenti di ogni nuovo cliente.
        Customer::observe(CustomerObserver::class);

        // Il link di recupero password segue APP_URL e non l'intestazione Host
        // della richiesta, che può essere falsa. Con APP_URL locale resta il
        // comportamento di Laravel (accesso da IP della rete).
        ResetPassword::createUrlUsing(function (User $user, string $token): string {
            $path = route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], false);
            $base = rtrim((string) config('app.url'), '/');

            return in_array(parse_url($base, PHP_URL_HOST), [null, false, 'localhost', '127.0.0.1'], true)
                ? url($path)
                : $base.$path;
        });

        Event::listen(JobProcessing::class, HoldJobsOfDisabledPlugins::class);

        // Il "root" è l'unico ruolo fisso rimasto: bypassa ogni controllo
        // di permesso/azione (Gate::allows, @can, $user->can(...), middleware
        // 'permission:...'), senza dover assegnargli manualmente ogni singolo
        // permesso - e resta valido automaticamente anche per i permessi
        // creati in futuro.
        Gate::before(fn (User $user, string $ability) => $user->isRoot() ? true : null);
    }
}
