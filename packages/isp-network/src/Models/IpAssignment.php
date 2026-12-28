<?php

namespace Modules\IspNetwork\Models;

use App\Models\CustomerSite;
use App\Models\SiteAssignment;
use Database\Factories\IpAssignmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IpAssignment extends Model
{
    /** @use HasFactory<IpAssignmentFactory> */
    use HasFactory;

    protected static function newFactory(): \Illuminate\Database\Eloquent\Factories\Factory
    {
        return IpAssignmentFactory::new();
    }

    protected $fillable = [
        'customer_site_id',
        'site_assignment_id',
        'assignment_type',
        'ip_address_id',
        'ip_subnet_id',
        'notes',
        'connection_type',
        'pppoe_username',
        'pppoe_password',
        'status',
        'assigned_at',
        'released_at',
    ];

    protected function casts(): array
    {
        return [
            // La password PPPoE non è mai salvata né letta in chiaro: il cast
            // 'encrypted' di Laravel la cifra con APP_KEY a livello di modello.
            'pppoe_password' => 'encrypted',
            'assigned_at' => 'datetime',
            'released_at' => 'datetime',
        ];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(CustomerSite::class, 'customer_site_id');
    }

    public function siteAssignment(): BelongsTo
    {
        return $this->belongsTo(SiteAssignment::class);
    }

    public function subnet(): BelongsTo
    {
        return $this->belongsTo(IpSubnet::class, 'ip_subnet_id');
    }

    public function ipAddress(): BelongsTo
    {
        return $this->belongsTo(IpAddress::class);
    }
}
