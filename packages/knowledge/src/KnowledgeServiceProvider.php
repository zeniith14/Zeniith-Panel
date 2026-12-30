<?php

namespace Modules\Knowledge;

use App\Support\Documents\DocumentLinkRegistry;
use Illuminate\Support\ServiceProvider;
use Modules\Knowledge\Support\KnowledgeArticleLinkTarget;

class KnowledgeServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'knowledge');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        $this->app->make(DocumentLinkRegistry::class)->register(new KnowledgeArticleLinkTarget);
    }
}
