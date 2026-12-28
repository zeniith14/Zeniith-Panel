<?php

namespace App\Support\Network;

/**
 * Etichette italiane e colori dei valori usati dalle pagine di infrastruttura.
 */
class InfrastructureLabels
{
    /** @var array<string, array{0: string, 1: string}> */
    private const STATUS = [
        'active' => ['Attivo', 'bg-success-50 text-success-700'],
        'available' => ['Libera', 'bg-success-50 text-success-700'],
        'used' => ['In uso', 'bg-info-50 text-info-700'],
        'reserved' => ['Riservata', 'bg-violet-50 text-violet-700'],
        'maintenance' => ['Manutenzione', 'bg-warning-50 text-warning-700'],
        'planned' => ['Pianificato', 'bg-ink-100 text-ink-600'],
        'degraded' => ['Degradato', 'bg-warning-50 text-warning-700'],
        'fault' => ['Guasto', 'bg-critical-50 text-critical-700'],
        'disabled' => ['Disabilitato', 'bg-ink-100 text-ink-500'],
        'retired' => ['Dismesso', 'bg-ink-100 text-ink-500'],
        'archived' => ['Archiviato', 'bg-ink-100 text-ink-500'],
    ];

    /** @return array{0: string, 1: string} */
    public static function status(?string $value): array
    {
        return self::STATUS[$value ?? ''] ?? [ucfirst((string) $value), 'bg-ink-100 text-ink-600'];
    }

    /**
     * @param  list<string>  $values
     * @return array<string, string>
     */
    public static function options(array $values): array
    {
        return collect($values)->mapWithKeys(fn (string $value) => [$value => self::status($value)[0] !== ucfirst($value) ? self::status($value)[0] : str_replace('_', ' ', ucfirst($value))])->all();
    }

    public static function humanize(?string $value): string
    {
        return $value === null || $value === '' ? '-' : str_replace('_', ' ', ucfirst($value));
    }
}
