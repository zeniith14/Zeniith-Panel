<?php

namespace App\Support\CustomerExtensions;

use App\Models\Customer;
use Closure;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Contracts\Support\Htmlable;

/** Una colonna che un plugin aggiunge all'elenco clienti. */
final readonly class CustomerListColumn
{
    /**
     * @param  Closure(Customer): (Htmlable|string|null)  $value
     * @param  (Closure(Builder, string): mixed)|null  $sort  Ordina l'elenco; senza, la colonna non è ordinabile.
     */
    public function __construct(
        public string $key,
        public string $label,
        public Closure $value,
        public ?Closure $sort = null,
    ) {}
}
