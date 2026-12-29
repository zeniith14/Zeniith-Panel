<?php

namespace Modules\Sales\Support;

use App\Models\Customer;
use App\Models\DocumentVersion;
use App\Models\User;
use App\Support\CustomerRecord\CustomerEvent;
use App\Support\CustomerRecord\CustomerRecordSource;
use Modules\Sales\Models\AcceptanceLink;

/** Le risposte del cliente nella sua cronologia. */
final class SalesCustomerRecord implements CustomerRecordSource
{
    public function permission(): ?string
    {
        return 'documents.view';
    }

    public function counters(Customer $customer, User $user): array
    {
        return [];
    }

    public function events(Customer $customer, User $user, int $limit): iterable
    {
        return AcceptanceLink::query()
            ->whereNotNull('decided_at')
            ->whereIn('document_version_id', DocumentVersion::query()->select('id')->whereIn('document_id', $customer->documents()->select('id')))
            ->with('version.document')->latest('decided_at')->limit($limit)->get()
            ->map(fn (AcceptanceLink $link): CustomerEvent => new CustomerEvent(
                key: "acceptance-{$link->id}",
                icon: $link->decision === AcceptanceLink::ACCEPTED ? 'check-circle' : 'alert-triangle',
                title: ($link->version->document->type === 'contract' ? 'Contratto' : 'Preventivo')
                    .($link->decision === AcceptanceLink::ACCEPTED ? ' accettato online' : ' rifiutato online'),
                at: $link->decided_at,
                text: trim("{$link->version->document->number} da {$link->signer_name} ({$link->signer_email})"),
                url: route('documents.versions.download', [$link->version->document_id, $link->document_version_id]),
            ));
    }
}
