<?php

namespace Modules\Signatures;

use App\Support\CustomerRecord\CustomerRecordRegistry;
use App\Support\Documents\DocumentLinkRegistry;
use App\Support\Documents\DocumentVersionActions;
use App\Support\Sequences\SequenceDefinition;
use App\Support\Sequences\SequenceRegistry;
use Illuminate\Support\ServiceProvider;
use Modules\Signatures\Models\SignatureRequest;
use Modules\Signatures\Support\SignatureCustomerRecord;
use Modules\Signatures\Support\SignatureLinkTarget;

class SignaturesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'signatures');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        $this->app->make(SequenceRegistry::class)->register(new SequenceDefinition(
            key: 'signature_request',
            label: 'Richieste di firma',
            description: 'Codice assegnato automaticamente a ogni richiesta di firma elettronica.',
            model: SignatureRequest::class,
            column: 'code',
            prefix: 'SIG',
            format: '{PREFIX}-{YYYY}/{SEQ}',
            isEditable: false,
        ));

        $this->app->make(DocumentVersionActions::class)->register('signatures::document-version-action');
        $this->app->make(DocumentLinkRegistry::class)->register(new SignatureLinkTarget);
        $this->app->make(CustomerRecordRegistry::class)->register(SignatureCustomerRecord::class);
    }
}
