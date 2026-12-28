<?php

namespace App\Enums;

enum DocumentVersionStatus: string
{
    case Active = 'active';
    case Superseded = 'superseded';
    case Voided = 'voided';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Attiva',
            self::Superseded => 'Sostituita',
            self::Voided => 'Annullata',
        };
    }
}
