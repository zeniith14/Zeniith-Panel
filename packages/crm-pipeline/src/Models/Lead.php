<?php

namespace Modules\CrmPipeline\Models;

use App\Models\Customer;
use App\Models\RecordActivity;
use App\Models\User;
use Database\Factories\LeadFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class Lead extends Model
{
    /** @use HasFactory<LeadFactory> */
    use HasFactory;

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
        'priority',
    ];

    protected function casts(): array
    {
        return [
            'estimated_value' => 'decimal:2',
            'priority' => 'integer',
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

    /** Storia del lead: note e cambi di fase. */
    public function activities(): HasMany
    {
        return $this->hasMany(LeadActivity::class)->latest();
    }

    /** Cose da fare con una scadenza: le stesse attività usate per i clienti. */
    public function todos(): MorphMany
    {
        return $this->morphMany(RecordActivity::class, 'subject');
    }

    /** La prossima cosa da fare: l'attività aperta con la scadenza più vicina. */
    public function nextTodo(): MorphOne
    {
        return $this->morphOne(RecordActivity::class, 'subject')
            ->ofMany(['due_date' => 'min', 'id' => 'min'], fn ($query) => $query->whereNull('completed_at'));
    }

    public function isOpen(): bool
    {
        return ! in_array($this->stage, [CrmStage::WON, CrmStage::LOST], true);
    }

    public function isConverted(): bool
    {
        return $this->converted_at !== null || $this->stage === CrmStage::WON;
    }

    protected static function booted(): void
    {
        // Le relazioni polimorfiche non hanno chiavi esterne.
        static::deleted(fn (self $lead) => $lead->todos()->delete());
    }
}
