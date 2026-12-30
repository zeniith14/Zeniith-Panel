<?php

namespace Modules\Billing;

use App\Contracts\AccountingSource;
use App\Contracts\CompanyProfile;
use App\Contracts\InvoiceDelivery;
use App\Contracts\InvoiceDrafter;
use App\Models\Customer;
use App\Models\DocumentLine;
use App\Models\DocumentTaxSummary;
use App\Support\CustomerRecord\CustomerRecordRegistry;
use App\Support\Documents\DocumentLinkRegistry;
use App\Support\Sequences\SequenceDefinition;
use App\Support\Sequences\SequenceRegistry;
use Illuminate\Support\ServiceProvider;
use Modules\Billing\Models\Invoice;
use Modules\Billing\Support\BillingAccountingSource;
use Modules\Billing\Support\BillingCompanyProfile;
use Modules\Billing\Support\BillingCustomerRecord;
use Modules\Billing\Support\BillingInvoiceDelivery;
use Modules\Billing\Support\BillingInvoiceDrafter;
use Modules\Billing\Support\InvoiceLinkTarget;

class BillingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(InvoiceDrafter::class, BillingInvoiceDrafter::class);
        $this->app->bind(CompanyProfile::class, BillingCompanyProfile::class);
        $this->app->bind(InvoiceDelivery::class, BillingInvoiceDelivery::class);
        $this->app->tag(BillingAccountingSource::class, AccountingSource::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'billing');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        // Il database cancella le fatture insieme al cliente, ma non le loro righe.
        Customer::deleting(function (Customer $customer): void {
            $invoices = Invoice::query()->select('id')->where('customer_id', $customer->id);

            DocumentLine::query()->where('lineable_type', Invoice::class)->whereIn('lineable_id', $invoices)->delete();
            DocumentTaxSummary::query()->where('lineable_type', Invoice::class)->whereIn('lineable_id', $invoices)->delete();
        });

        $sequences = $this->app->make(SequenceRegistry::class);

        $sequences->register(new SequenceDefinition(
            key: 'invoice',
            label: 'Fatture',
            description: 'Numero assegnato quando si emette la fattura. Da quel momento non cambia più.',
            model: Invoice::class,
            column: 'number',
            prefix: 'FT',
            format: '{PREFIX}-{YYYY}/{SEQ}',
            isFiscal: true,
            isEditable: false,
        ));

        $sequences->register(new SequenceDefinition(
            key: 'credit_note',
            label: 'Note di credito',
            description: 'Numero fiscale assegnato all\'emissione della nota di credito. Non modificabile.',
            model: Invoice::class,
            column: 'number',
            prefix: 'NC',
            format: '{PREFIX}-{YYYY}/{SEQ}',
            isFiscal: true,
            isEditable: false,
        ));

        $this->app->make(CustomerRecordRegistry::class)->register(BillingCustomerRecord::class);
        $this->app->make(DocumentLinkRegistry::class)->register(new InvoiceLinkTarget);
    }
}
