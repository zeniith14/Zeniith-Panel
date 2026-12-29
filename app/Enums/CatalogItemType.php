<?php

namespace App\Enums;

enum CatalogItemType: string
{
    case Product = 'product';
    case Service = 'service';
    case Subscription = 'subscription';

    public function label(): string
    {
        return match ($this) {
            self::Product => 'Prodotto',
            self::Service => 'Servizio',
            self::Subscription => 'Abbonamento',
        };
    }
}
