<?php

namespace Modules\DaneaSync\Support;

use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\ExternalIdentifier;
use Illuminate\Database\Eloquent\Builder;

/**
 * Collegamento tra i record del pannello e quelli di Danea, tenuto nella
 * tabella external_identifiers del core: clienti e sedi non hanno colonne per Danea.
 */
final class DaneaLink
{
    public const PROVIDER = 'danea';

    /** Il collegamento di un record. Usa externalIdentifiers se è già caricata. */
    public static function of(Customer|CustomerSite $record): ?ExternalIdentifier
    {
        return $record->externalIdentifiers->firstWhere('provider', self::PROVIDER);
    }

    /** @param class-string<Customer|CustomerSite> $type */
    public static function query(string $type): Builder
    {
        return ExternalIdentifier::query()->where('provider', self::PROVIDER)->where('entity_type', $type);
    }

    /** Le chiavi delle sedi ("legal", "destination:91") si ripetono in ogni cliente. */
    public static function siteId(Customer $customer, string $siteKey): string
    {
        return "{$customer->id}:{$siteKey}";
    }

    /** @param array<string, mixed> $attributes */
    public static function save(Customer|CustomerSite $record, string $externalId, array $attributes = []): ExternalIdentifier
    {
        return $record->setExternalId(self::PROVIDER, $externalId, $attributes);
    }
}
