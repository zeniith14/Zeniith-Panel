<?php

namespace App\Models;

use Database\Factories\AssetFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Asset extends Model
{
    /** @use HasFactory<AssetFactory> */
    use HasFactory;

    protected $fillable = [
        'asset_profile_id',
        'serial_number',
        'mac_address',
        'status',
        'purchased_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'purchased_at' => 'date',
        ];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(AssetProfile::class, 'asset_profile_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(AssetAssignment::class);
    }

    /**
     * Assegnazione attiva corrente (sede in cui è installato), se presente.
     */
    public function currentAssignment(): HasMany
    {
        return $this->assignments()->whereNull('unassigned_at');
    }
}
