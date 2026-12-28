<?php

namespace Modules\CrmPipeline\Models;

use App\Models\Customer;
use App\Models\User;
use Database\Factories\LeadFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Lead extends Model
{
    /** @use HasFactory<LeadFactory> */
    use HasFactory;

    /** Stadi in ordine: usato per capire se uno stadio precede un altro (vedi isPastStage()). */
    public const STAGES = ['new', 'qualified', 'proposal', 'won', 'lost'];

    protected $fillable = [
        'company_name',
        'contact_name',
        'email',
        'phone',
        'source',
        'stage',
        'stage_changed_at',
        'estimated_value',
        'expected_close_date',
        'notes',
        'lost_reason',
        'owner_id',
        'customer_id',
        'converted_at',
    ];

    protected function casts(): array
    {
        return [
            'estimated_value' => 'decimal:2',
            'expected_close_date' => 'date',
            'stage_changed_at' => 'datetime',
            'converted_at' => 'datetime',
        ];
    }

    protected static function newFactory(): Factory
    {
        return LeadFactory::new();
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(LeadActivity::class)->latest();
    }

    public function isOpen(): bool
    {
        return ! in_array($this->stage, ['won', 'lost'], true);
    }
}
