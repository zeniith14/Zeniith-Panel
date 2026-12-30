<?php

namespace Modules\Accounting\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/** Una registrazione non si modifica né si elimina: si corregge con uno storno. */
class Entry extends Model
{
    public const JOURNALS = ['sales' => 'Vendite', 'purchases' => 'Acquisti', 'bank' => 'Banca', 'cash' => 'Cassa', 'misc' => 'Varie'];

    protected $table = 'accounting_entries';

    protected $fillable = ['number', 'journal', 'entry_date', 'description', 'partner', 'source_key', 'reversal_of_id', 'created_by_id'];

    protected function casts(): array
    {
        return ['entry_date' => 'date'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Le registrazioni contabili non si modificano.'));
        static::deleting(fn () => throw new LogicException('Le registrazioni contabili non si eliminano.'));
    }

    public function lines(): HasMany
    {
        return $this->hasMany(Line::class)->orderBy('id');
    }

    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reversal_of_id');
    }
}
