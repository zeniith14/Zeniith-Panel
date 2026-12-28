<?php

namespace App\Models;

use Database\Factories\ContractSectionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Un "capitolo" riusabile di contratto (es. Condizioni generali, SLA,
 * Privacy) - come le sezioni del vecchio sistema: più template possono
 * comporsi con le stesse sezioni, in un ordine scelto per ciascuno.
 */
class ContractSection extends Model
{
    /** @use HasFactory<ContractSectionFactory> */
    use HasFactory;

    protected $fillable = ['title', 'slug', 'body', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function templates(): BelongsToMany
    {
        return $this->belongsToMany(DocumentTemplate::class)->withPivot('sort_order');
    }
}
