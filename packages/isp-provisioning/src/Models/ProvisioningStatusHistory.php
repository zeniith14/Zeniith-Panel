<?php

namespace Modules\IspProvisioning\Models;

use App\Models\SiteAssignment;
use App\Models\User;
use Database\Factories\ProvisioningStatusHistoryFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProvisioningStatusHistory extends Model
{
    /** @use HasFactory<ProvisioningStatusHistoryFactory> */
    use HasFactory;

    protected static function newFactory(): Factory
    {
        return ProvisioningStatusHistoryFactory::new();
    }

    protected $fillable = [
        'site_assignment_id',
        'from_status',
        'to_status',
        'note',
        'changed_by_id',
        'changed_at',
    ];

    protected function casts(): array
    {
        return [
            'changed_at' => 'datetime',
        ];
    }

    public function siteAssignment(): BelongsTo
    {
        return $this->belongsTo(SiteAssignment::class);
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by_id');
    }
}
