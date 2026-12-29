<?php

namespace Modules\Projects;

use App\Contracts\TicketRelatedRecords;
use App\Support\CustomerExtensions\CustomerExtensionRegistry;
use App\Support\Documents\DocumentLinkRegistry;
use App\Support\Sequences\SequenceDefinition;
use App\Support\Sequences\SequenceRegistry;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Modules\Projects\Models\Project;
use Modules\Projects\Models\Task;
use Modules\Projects\Support\ProjectCustomerExtension;
use Modules\Projects\Support\ProjectLinkTarget;
use Modules\Projects\Support\TicketTasks;

class ProjectsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'projects');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        $this->app->make(SequenceRegistry::class)->register(new SequenceDefinition(
            key: 'project',
            label: 'Progetti',
            description: 'Assegnato quando si crea il progetto.',
            model: Project::class,
            column: 'number',
            prefix: 'PRJ',
        ));

        $this->app->make(DocumentLinkRegistry::class)->register(ProjectLinkTarget::make());
        $this->app->make(CustomerExtensionRegistry::class)->register(ProjectCustomerExtension::class);

        // Il collegamento visto dall'altra parte: pagina dell'ordine di lavoro e scheda del ticket.
        View::composer('projects::work-order-tasks', fn ($view) => $view->with('linkedTasks',
            Task::query()->with('project')->where('linked_type', 'work_order')->where('linked_id', $view->workOrder->id)->get()));
        $this->app->tag(TicketTasks::class, TicketRelatedRecords::class);
    }
}
