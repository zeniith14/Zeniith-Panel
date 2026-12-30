<?php

namespace Modules\Events\Models;

use App\Support\LocalDate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Gli orari sono "da orologio": salvati come sono stati scritti. */
class Event extends Model
{
    protected $fillable = ['name', 'slug', 'starts_at', 'ends_at', 'location', 'description', 'seats', 'is_published'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'is_published' => 'boolean', 'seats' => 'integer'];
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(Registration::class);
    }

    public function taken(): int
    {
        return $this->registrations()->where('status', '!=', 'cancelled')->count();
    }

    public function acceptsRegistrations(): bool
    {
        return $this->is_published && $this->starts_at->gt(LocalDate::wallClock());
    }
}
