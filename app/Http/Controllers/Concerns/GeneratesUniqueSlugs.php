<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait GeneratesUniqueSlugs
{
    /**
     * Slug univoco su una tabella: parte da quello richiesto (o dal nome) e aggiunge un suffisso se occupato.
     */
    protected function uniqueSlug(string $table, ?string $requested, string $fallbackName, ?int $ignoreId = null, string $column = 'slug'): string
    {
        $base = Str::slug($requested ?: $fallbackName) ?: 'item';
        $candidate = $base;
        $suffix = 2;

        while (DB::table($table)->where($column, $candidate)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $candidate = $base.'-'.$suffix++;
        }

        return $candidate;
    }
}
