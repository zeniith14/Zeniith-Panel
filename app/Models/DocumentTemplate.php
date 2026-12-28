<?php

namespace App\Models;

use Database\Factories\DocumentTemplateFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DocumentTemplate extends Model
{
    /** @use HasFactory<DocumentTemplateFactory> */
    use HasFactory;

    protected $fillable = ['name', 'slug', 'contract_type', 'body', 'is_active', 'created_by_id', 'updated_by_id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    /**
     * I "capitoli" composti col template, nell'ordine scelto per questo
     * template specifico (stessa sezione può comparire in più template,
     * in posizioni diverse).
     */
    public function sections(): BelongsToMany
    {
        return $this->belongsToMany(ContractSection::class)->withPivot('sort_order')->orderByPivot('sort_order');
    }

    /**
     * Corpo completo da renderizzare: il body del template seguito dalle
     * sezioni composte in ordine - stesso principio del vecchio contratto
     * a più capitoli, senza bisogno di un motore di assemblaggio a parte:
     * i placeholder di ogni sezione sono sostituiti nello stesso passaggio.
     */
    public function fullBody(): string
    {
        return $this->body.$this->sections->pluck('body')->implode('');
    }
}
