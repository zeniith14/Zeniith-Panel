<?php

namespace Modules\Marketing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MarketingAutomation extends Model
{
    protected $fillable = ['list_id', 'name', 'active_since'];

    protected function casts(): array
    {
        return ['active_since' => 'datetime'];
    }

    public function steps(): HasMany
    {
        return $this->hasMany(MarketingAutomationStep::class, 'automation_id')->orderBy('delay_days')->orderBy('id');
    }

    public function list(): BelongsTo
    {
        return $this->belongsTo(MarketingList::class, 'list_id');
    }
}
