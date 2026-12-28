<?php

namespace App\Models;

use Database\Factories\ServicePlanFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServicePlan extends Model
{
    /** @use HasFactory<ServicePlanFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'service_type',
        'bandwidth_down_mbps',
        'bandwidth_up_mbps',
        'monthly_price',
        'provisioning_profile',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'monthly_price' => 'decimal:2',
            'provisioning_profile' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(SiteAssignment::class);
    }
}
