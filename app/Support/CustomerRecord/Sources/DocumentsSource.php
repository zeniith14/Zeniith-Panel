<?php

namespace App\Support\CustomerRecord\Sources;

use App\Models\Customer;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\User;
use App\Support\CustomerRecord\CustomerCounter;
use App\Support\CustomerRecord\CustomerEvent;
use App\Support\CustomerRecord\CustomerRecordSource;

/** Contratti, preventivi e gli altri documenti generati o caricati. */
final class DocumentsSource implements CustomerRecordSource
{
    public function permission(): ?string
    {
        return 'documents.view';
    }

    public function counters(Customer $customer, User $user): array
    {
        return [
            new CustomerCounter('Contratti', 'folder', $customer->documents()->where('type', 'contract')->count(), route('documents.index', ['customer_id' => $customer->id, 'type' => 'contract']), order: 20),
            new CustomerCounter('Preventivi', 'receipt', $customer->documents()->whereIn('type', ['quote', 'purchase_order'])->count(), route('quotes.index', $customer), order: 60),
        ];
    }

    public function events(Customer $customer, User $user, int $limit): iterable
    {
        yield from DocumentVersion::query()
            ->whereIn('document_id', $customer->documents()->select('id'))
            ->with(['document:id,title', 'generatedBy:id,name'])
            ->latest('id')->limit($limit)->get()
            ->map(fn (DocumentVersion $version): CustomerEvent => new CustomerEvent(
                key: "document-version-{$version->id}",
                icon: 'folder',
                title: $version->version_number > 1 ? "Documento aggiornato (versione {$version->version_number})" : 'Documento aggiunto',
                at: $version->generated_at ?? $version->created_at,
                text: $version->document->title,
                author: $version->generatedBy?->name,
                url: route('documents.versions.download', [$version->document_id, $version->id]),
            ));

        // I documenti senza versioni (rapporti di intervento) hanno solo la data di creazione.
        yield from $customer->documents()->whereDoesntHave('versions')->latest('id')->limit($limit)->get()
            ->map(fn (Document $document): CustomerEvent => new CustomerEvent(
                key: "document-{$document->id}",
                icon: 'folder',
                title: 'Documento aggiunto',
                at: $document->created_at,
                text: $document->title,
            ));
    }
}
