<?php

namespace Modules\DaneaSync\Models;

use App\Models\Customer;
use Database\Factories\DaneaCustomerContactFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DaneaCustomerContact extends Model
{
    /** @use HasFactory<DaneaCustomerContactFactory> */
    use HasFactory;

    protected $fillable = [
        'customer_id',
        'danea_contact_key',
        'name',
        'is_admin_reference',
        'phone',
        'mobile',
        'fax',
        'email',
        'pec',
        'notes',
        'danea_data',
        'source_synced_at',
    ];

    protected function casts(): array
    {
        return [
            'is_admin_reference' => 'boolean',
            'danea_data' => 'array',
            'source_synced_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    protected static function newFactory(): Factory
    {
        return DaneaCustomerContactFactory::new();
    }
}
