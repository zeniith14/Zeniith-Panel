<?php

namespace App\Models;

use Database\Factories\TaxRateFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TaxRate extends Model
{
    /** @use HasFactory<TaxRateFactory> */
    use HasFactory;

    public const NATURE = [
        'N1', 'N2.1', 'N2.2', 'N3.1', 'N3.2', 'N3.3', 'N3.4', 'N3.5', 'N3.6', 'N4', 'N5',
        'N6.1', 'N6.2', 'N6.3', 'N6.4', 'N6.5', 'N6.6', 'N6.7', 'N6.8', 'N6.9', 'N7',
    ];

    public const ESIGIBILITA = ['I' => 'Immediata', 'D' => 'Differita', 'S' => 'Scissione dei pagamenti'];

    protected $fillable = ['name', 'rate', 'natura', 'esigibilita', 'is_default', 'is_active'];

    protected function casts(): array
    {
        return ['rate' => 'decimal:2', 'is_default' => 'boolean', 'is_active' => 'boolean'];
    }

    public static function default(): ?self
    {
        return self::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('id')->first();
    }
}
