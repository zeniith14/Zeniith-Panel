<?php

namespace App\Enums;

enum PlaceholderCategory: string
{
    case Customer = 'customer';
    case Site = 'site';
    case Offer = 'offer';
    case Network = 'network';
    case Document = 'document';
    case Quote = 'quote';

    public function label(): string
    {
        return match ($this) {
            self::Customer => 'Cliente',
            self::Site => 'Sede',
            self::Offer => 'Offerta/Tariffa',
            self::Network => 'Rete/PPPoE',
            self::Document => 'Documento',
            self::Quote => 'Preventivo',
        };
    }
}
