<?php

namespace Modules\Helpdesk;

use App\Contracts\TicketDesk;
use App\Support\CustomerRecord\CustomerRecordRegistry;
use App\Support\Documents\CoreLinkTarget;
use App\Support\Documents\DocumentLinkRegistry;
use App\Support\Sequences\SequenceDefinition;
use App\Support\Sequences\SequenceRegistry;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Modules\Helpdesk\Console\CloseStaleTickets;
use Modules\Helpdesk\Console\FetchMail;
use Modules\Helpdesk\Models\Stage;
use Modules\Helpdesk\Models\Ticket;
use Modules\Helpdesk\Support\HelpdeskCustomerRecord;
use Modules\Helpdesk\Support\InternalTicketDesk;

class HelpdeskServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/helpdesk.php', 'helpdesk');
        $this->app->bind(TicketDesk::class, InternalTicketDesk::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'helpdesk');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        if ($this->app->runningInConsole()) {
            $this->commands([FetchMail::class, CloseStaleTickets::class]);
            $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
                $schedule->command(FetchMail::class)->everyMinute()->withoutOverlapping(10);
                $schedule->command(CloseStaleTickets::class)->dailyAt('03:30')->withoutOverlapping();
            });
        }

        $this->app->make(SequenceRegistry::class)->register(new SequenceDefinition(
            key: 'ticket',
            label: 'Ticket',
            description: 'Numero assegnato all\'apertura. Dal ticket si può correggere a mano.',
            model: Ticket::class,
            column: 'number',
            prefix: 'TK',
        ));

        $this->app->make(DocumentLinkRegistry::class)->register(new CoreLinkTarget('ticket', 'Ticket', 'number',
            fn () => Ticket::query(),
            fn (Ticket $ticket): array => ['title' => "{$ticket->number} {$ticket->title}", 'url' => route('tickets.show', $ticket), 'customer_id' => $ticket->customer_id]));

        // Contatore ed eventi nella scheda cliente, se il pannello ha il registro.
        if (class_exists(CustomerRecordRegistry::class)) {
            $this->app->make(CustomerRecordRegistry::class)->register(HelpdeskCustomerRecord::class);
        }

        // Riquadri inclusi dalle pagine del core (scheda cliente e ordine di
        // lavoro): ricevono qui i propri dati, il core non li conosce.
        View::composer('helpdesk::work-orders.tickets', fn ($view) => $view->with(
            'tickets',
            Ticket::query()->with('stage')->whereHas('workOrders', fn ($query) => $query->whereKey($view->workOrder->id))->latest('id')->get(),
        ));
        View::composer('helpdesk::clients.tickets', fn ($view) => $view->with([
            'tickets' => Ticket::query()->with('stage', 'assignee')->where('customer_id', $view->customer->id)->active()->latest('id')->limit(5)->get(),
            'openCount' => Ticket::query()->where('customer_id', $view->customer->id)->active()->count(),
            'closedCount' => Ticket::query()->where('customer_id', $view->customer->id)
                ->whereHas('stage', fn ($stage) => $stage->whereNotIn('category', Stage::ACTIVE))->count(),
        ]));
    }
}
