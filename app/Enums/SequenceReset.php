<?php

namespace App\Enums;

use Carbon\CarbonInterface;

/** Ogni quanto il progressivo di una numerazione riparte da 1. */
enum SequenceReset: string
{
    case Never = 'never';
    case Yearly = 'yearly';
    case Monthly = 'monthly';

    public function label(): string
    {
        return match ($this) {
            self::Never => 'Mai',
            self::Yearly => 'Ogni anno',
            self::Monthly => 'Ogni mese',
        };
    }

    /** Il periodo a cui appartiene una data: quando cambia, si riparte da 1. */
    public function period(CarbonInterface $at): string
    {
        return match ($this) {
            self::Never => '',
            self::Yearly => $at->format('Y'),
            self::Monthly => $at->format('Y-m'),
        };
    }
}
