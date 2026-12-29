<?php

namespace App\Models;

use App\Enums\DocumentVersionStatus;
use App\Support\Sequences\SequenceGenerator;
use Database\Factories\DocumentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Document extends Model
{
    /** @use HasFactory<DocumentFactory> */
    use HasFactory;

    protected $fillable = ['customer_id', 'customer_site_id', 'document_template_id', 'source_document_id', 'converted_from_id', 'site_assignment_id', 'title', 'type', 'path', 'archived_at', 'number', 'number_locked_at', 'document_folder_id'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime', 'number_locked_at' => 'datetime'];
    }

    public function folder(): BelongsTo
    {
        return $this->belongsTo(DocumentFolder::class, 'document_folder_id');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(DocumentTag::class, 'document_tag')->orderBy('name');
    }

    public function links(): HasMany
    {
        return $this->hasMany(DocumentLink::class);
    }

    public function shareLinks(): HasMany
    {
        return $this->hasMany(DocumentShareLink::class)->latest('id');
    }

    /** Caricato a mano: solo a questi si può sostituire il file. */
    public function isUploaded(): bool
    {
        return ($this->latestVersion?->parameters['uploaded'] ?? false) === true;
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(DocumentTemplate::class, 'document_template_id');
    }

    public function siteAssignment(): BelongsTo
    {
        return $this->belongsTo(SiteAssignment::class);
    }

    public function customerSite(): BelongsTo
    {
        return $this->belongsTo(CustomerSite::class);
    }

    /**
     * Il numero si corregge finché il preventivo è una bozza: non inviato
     * dal pannello, non annullato e non usato per un contratto.
     */
    public function canRenumber(): bool
    {
        return $this->type === 'quote'
            && app(SequenceGenerator::class)->isEditable('quote')
            && $this->number !== null
            && $this->number_locked_at === null
            && $this->customer_site_id !== null
            && $this->document_template_id !== null
            && $this->latestVersion?->status === DocumentVersionStatus::Active
            && ! $this->generatedDocuments()->exists();
    }

    /**
     * Il documento da cui questo è nato (es. il preventivo di partenza di un
     * contratto) - stesso principio dei "document_source_links" del vecchio
     * sistema, semplificato a un singolo riferimento diretto.
     */
    public function sourceDocument(): BelongsTo
    {
        return $this->belongsTo(self::class, 'source_document_id');
    }

    public function generatedDocuments(): HasMany
    {
        return $this->hasMany(self::class, 'source_document_id');
    }

    public function interventionReport(): HasOne
    {
        return $this->hasOne(InterventionReport::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(DocumentVersion::class)->orderByDesc('version_number');
    }

    public function latestVersion(): HasOne
    {
        return $this->hasOne(DocumentVersion::class)->ofMany('version_number', 'max');
    }
}
