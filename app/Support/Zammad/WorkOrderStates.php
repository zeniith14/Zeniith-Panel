<?php

namespace App\Support\Zammad;

/**
 * Corrispondenza tra gli stati dei ticket Zammad e lo stato "grosso" dell'ordine
 * di lavoro (quello usato da calendario, contatori e permessi).
 */
class WorkOrderStates
{
    /** @var list<string> */
    public const ZAMMAD = ['new', 'open', 'In lavorazione', 'pending reminder', 'pending close', 'closed', 'annullato', 'merged'];

    /** Stato Zammad da scrivere quando l'ordine cambia stato dal gestionale. */
    private const FOR_STATUS = [
        'scheduled' => 'open',
        'in_progress' => 'In lavorazione',
        'completed' => 'closed',
        'cancelled' => 'annullato',
    ];

    public static function statusFor(?string $zammadState): string
    {
        return match (mb_strtolower(trim((string) $zammadState))) {
            'in lavorazione' => 'in_progress',
            'closed' => 'completed',
            'annullato', 'merged' => 'cancelled',
            default => 'scheduled',
        };
    }

    public static function zammadStateFor(string $status): string
    {
        return self::FOR_STATUS[$status] ?? 'open';
    }
}
