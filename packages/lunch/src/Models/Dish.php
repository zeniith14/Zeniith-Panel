<?php

namespace Modules\Lunch\Models;

use App\Support\LocalDate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Dish extends Model
{
    protected $table = 'lunch_dishes';

    protected $fillable = ['served_on', 'name', 'supplier', 'price', 'order_by'];

    protected function casts(): array
    {
        return ['served_on' => 'date', 'price' => 'decimal:2'];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** Si ordina fino all'ora indicata del giorno stesso. */
    public function isOpen(): bool
    {
        return LocalDate::wallClock()->format('Y-m-d H:i') <= $this->served_on->format('Y-m-d').' '.substr((string) $this->order_by, 0, 5);
    }
}
