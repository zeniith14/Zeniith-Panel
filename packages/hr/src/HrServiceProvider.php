<?php

namespace Modules\Hr;

use App\Contracts\AgendaSource;
use App\Enums\SequenceReset;
use App\Support\CustomerRecord\CustomerRecordRegistry;
use App\Support\Documents\DocumentLinkRegistry;
use App\Support\Sequences\SequenceDefinition;
use App\Support\Sequences\SequenceRegistry;
use Illuminate\Support\ServiceProvider;
use Modules\Hr\Models\Employee;
use Modules\Hr\Models\ExpenseReport;
use Modules\Hr\Support\EmployeeLinkTarget;
use Modules\Hr\Support\ExpenseReportLinkTarget;
use Modules\Hr\Support\HrExpenseCustomerRecord;
use Modules\Hr\Support\LeaveAgenda;

class HrServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([LeaveAgenda::class], AgendaSource::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'hr');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        $sequences = $this->app->make(SequenceRegistry::class);

        $sequences->register(new SequenceDefinition(
            key: 'employee',
            label: 'Dipendenti (Matricola)',
            description: 'Matricola assegnata automaticamente ai nuovi dipendenti.',
            model: Employee::class,
            column: 'code',
            prefix: 'DIP',
            format: '{PREFIX}-{SEQ}',
            digits: 5,
            reset: SequenceReset::Never,
        ));

        $sequences->register(new SequenceDefinition(
            key: 'expense_report',
            label: 'Note spese',
            description: 'Codice progressivo delle note spese dipendenti.',
            model: ExpenseReport::class,
            column: 'code',
            prefix: 'NS',
            format: '{PREFIX}-{YYYY}/{SEQ}',
            isEditable: false,
        ));

        $links = $this->app->make(DocumentLinkRegistry::class);
        $links->register(new EmployeeLinkTarget);
        $links->register(new ExpenseReportLinkTarget);

        $this->app->make(CustomerRecordRegistry::class)->register(HrExpenseCustomerRecord::class);
    }
}
