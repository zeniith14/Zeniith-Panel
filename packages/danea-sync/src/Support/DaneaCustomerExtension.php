<?php

namespace Modules\DaneaSync\Support;

use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\ExternalIdentifier;
use App\Support\CustomerExtensions\CustomerExtension;
use App\Support\CustomerExtensions\CustomerListColumn;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Modules\DaneaSync\Models\DaneaCustomerContact;
use Modules\DaneaSync\Models\DaneaCustomerProfile;

/** Tutto ciò che nelle pagine dei clienti riguarda Danea. */
final class DaneaCustomerExtension extends CustomerExtension
{
    public function prepareList(Builder $query): void
    {
        $query->with(['externalIdentifiers', 'sites.externalIdentifiers']);
    }

    public function listColumns(): array
    {
        return [
            new CustomerListColumn(
                key: 'danea_code',
                label: 'Codice Danea',
                value: fn (Customer $customer): ?string => DaneaLink::of($customer)?->external_code,
                sort: fn (Builder $query, string $direction) => $query->orderBy(
                    DaneaLink::query(Customer::class)->select('external_code')->whereColumn('entity_id', 'customers.id'),
                    $direction,
                ),
            ),
            new CustomerListColumn(
                key: 'danea_status',
                label: 'Danea',
                value: fn (Customer $customer): Htmlable => view('danea-sync::clients.status', ['link' => DaneaLink::of($customer)]),
            ),
        ];
    }

    public function nameBadge(Customer $customer): ?Htmlable
    {
        return DaneaLink::of($customer)?->data['connectivity'] ?? false
            ? view('danea-sync::clients.connectivity', ['customer' => $customer])
            : null;
    }

    public function search(Builder $query, string $like): void
    {
        $query->orWhereHas('daneaLink', fn (Builder $link) => $link->where('external_code', 'like', $like));
    }

    public function details(Customer $customer): array
    {
        $code = DaneaLink::of($customer)?->external_code;

        return $code === null ? [] : ['Cod. Danea' => $code];
    }

    public function formView(): string
    {
        return 'danea-sync::clients.form';
    }

    public function rules(?Customer $customer): array
    {
        return [
            'danea_code' => [
                'nullable', 'string', 'max:50',
                Rule::unique(ExternalIdentifier::class, 'external_code')
                    ->where(fn ($query) => $query->where('provider', DaneaLink::PROVIDER)->where('entity_type', Customer::class))
                    ->ignore($customer === null ? null : DaneaLink::of($customer)),
            ],
        ];
    }

    public function save(Customer $customer, array $data): void
    {
        // Campo assente (es. richiesta da un'altra pagina): non si tocca nulla.
        if (! array_key_exists('danea_code', $data)) {
            return;
        }

        if (blank($data['danea_code'])) {
            $customer->externalIdentifiers()->where('provider', DaneaLink::PROVIDER)->delete();
        } else {
            DaneaLink::save($customer, trim($data['danea_code']));
        }
    }

    public function siteManager(CustomerSite $site): ?string
    {
        return DaneaLink::of($site) === null ? null : 'Danea';
    }

    public function names(): iterable
    {
        foreach (DaneaCustomerProfile::query()->whereNotNull('contact')->get(['customer_id', 'contact']) as $profile) {
            yield [$profile->customer_id, $profile->contact];
        }
        foreach (DaneaCustomerContact::query()->whereNotNull('name')->get(['customer_id', 'name']) as $contact) {
            yield [$contact->customer_id, $contact->name];
        }
    }

    public function phones(): iterable
    {
        foreach ([DaneaCustomerProfile::class, DaneaCustomerContact::class] as $model) {
            foreach ($model::query()->get(['customer_id', 'phone', 'mobile']) as $row) {
                yield [$row->customer_id, (string) $row->phone];
                yield [$row->customer_id, (string) $row->mobile];
            }
        }
    }
}
