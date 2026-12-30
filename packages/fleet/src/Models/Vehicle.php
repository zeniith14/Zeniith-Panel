<?php

namespace Modules\Fleet\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vehicle extends Model
{
    protected $table = 'fleet_vehicles';

    protected $fillable = ['plate', 'model', 'driver_id', 'fuel', 'odometer', 'is_active', 'notes'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'odometer' => 'integer'];
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function deadlines(): HasMany
    {
        return $this->hasMany(Deadline::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }
}
