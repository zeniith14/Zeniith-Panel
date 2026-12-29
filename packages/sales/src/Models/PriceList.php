<?php

namespace Modules\Sales\Models;

use App\Support\LocalDate;
use Database\Factories\PriceListFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PriceList extends Model
{
    /** @use HasFactory<PriceListFactory> */
    use HasFactory;

    protected $fillable = ['name', 'is_default', 'is_active', 'valid_from', 'valid_to'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'is_active' => 'boolean', 'valid_from' => 'date', 'valid_to' => 'date'];
    }

    protected static function newFactory(): Factory
    {
        return PriceListFactory::new();
    }

    public function items(): HasMany
    {
        return $this->hasMany(PriceListItem::class);
    }

    /** @param Builder<PriceList> $query Attivi e validi oggi. */
    public function scopeCurrent(Builder $query): void
    {
        $query->where('is_active', true)
            ->where(fn (Builder $from) => $from->whereNull('valid_from')->orWhereDate('valid_from', '<=', LocalDate::today()))
            ->where(fn (Builder $to) => $to->whereNull('valid_to')->orWhereDate('valid_to', '>=', LocalDate::today()));
    }
}
