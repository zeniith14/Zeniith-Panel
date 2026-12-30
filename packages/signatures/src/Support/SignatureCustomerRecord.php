<?php

namespace Modules\Signatures\Support;

use App\Models\Customer;
use App\Models\User;
use App\Support\CustomerRecord\CustomerCounter;
use App\Support\CustomerRecord\CustomerEvent;
use App\Support\CustomerRecord\CustomerRecordSource;
use Modules\Signatures\Models\SignatureRequest;

/** Richieste di firma elettronica nella scheda cliente. */
final class SignatureCustomerRecord implements CustomerRecordSource
{
    public function permission(): ?string
    {
        return 'signatures.view';
    }

    public function counters(Customer $customer, User $user): array
    {
        $query = SignatureRequest::query()->where('customer_id', $customer->id);
        $pending = (clone $query)->whereIn('status', ['pending', 'partially_signed'])->count();

        return [new CustomerCounter(
            label: 'Firme',
            icon: 'edit',
            count: $query->count(),
            url: route('signatures.index', ['customer_id' => $customer->id]),
            detail: $pending > 0 ? ($pending === 1 ? '1 in attesa' : "{$pending} in attesa") : null,
            alert: false,
            order: 55,
        )];
    }

    public function events(Customer $customer, User $user, int $limit): iterable
    {
        yield from SignatureRequest::query()
            ->where('customer_id', $customer->id)
            ->with('creator:id,name')
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(fn (SignatureRequest $req): CustomerEvent => new CustomerEvent(
                key: "signature-{$req->id}",
                icon: 'edit',
                title: "Firma {$req->code} — ".(SignatureRequest::STATUSES[$req->effectiveStatus()] ?? $req->status),
                at: $req->completed_at ?? $req->created_at,
                text: $req->title,
                author: $req->creator?->name,
                url: route('signatures.show', $req),
            ));
    }
}
