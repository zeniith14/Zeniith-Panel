<?php

namespace Modules\Marketing\Models;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketingSubscriber extends Model
{
    public const STATUSES = [
        'subscribed' => 'Iscritto',
        'unsubscribed' => 'Disiscritto',
        'bounced' => 'Respinto (bounce)',
    ];

    protected $fillable = [
        'list_id',
        'customer_id',
        'email',
        'name',
        'company',
        'status',
        'unsubscribe_token',
        'unsubscribed_at',
    ];

    protected function casts(): array
    {
        return ['unsubscribed_at' => 'datetime'];
    }

    public function list(): BelongsTo
    {
        return $this->belongsTo(MarketingList::class, 'list_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
