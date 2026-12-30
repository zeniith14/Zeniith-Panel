<?php

namespace Modules\Marketing\Models;

use Illuminate\Database\Eloquent\Model;

class MarketingAutomationStep extends Model
{
    protected $fillable = ['automation_id', 'delay_days', 'subject', 'body'];

    protected function casts(): array
    {
        return ['delay_days' => 'integer'];
    }
}
