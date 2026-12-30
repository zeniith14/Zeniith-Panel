<?php

namespace Modules\Helpdesk\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Colonna della board. Il nome è libero, la categoria dice al pannello come
 * trattare i ticket che ci stanno dentro.
 */
class Stage extends Model
{
    public const CATEGORIES = [
        'open' => 'Aperto',
        'waiting' => 'In attesa (SLA in pausa)',
        'done' => 'Risolto',
        'cancelled' => 'Annullato',
    ];

    /** Categorie in cui c'è ancora qualcosa da fare. */
    public const ACTIVE = ['open', 'waiting'];

    protected $table = 'helpdesk_stages';

    protected $fillable = ['name', 'category', 'position'];

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public static function first(string $category): self
    {
        return self::query()->where('category', $category)->orderBy('position')->orderBy('id')->firstOrFail();
    }

    /** Come si chiama per il cliente: i nomi delle colonne sono interni. */
    public function customerLabel(): string
    {
        return match ($this->category) {
            'open' => 'In lavorazione',
            'waiting' => 'Aspettiamo una tua risposta',
            'done' => 'Risolta',
            default => 'Annullata',
        };
    }

    public function isClosed(): bool
    {
        return ! in_array($this->category, self::ACTIVE, true);
    }
}
