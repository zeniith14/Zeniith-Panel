<?php

namespace Modules\Maintenance\Models;

use Illuminate\Database\Eloquent\Model;

class Equipment extends Model
{
    protected $table = 'maintenance_equipment';

    protected $fillable = ['name', 'serial', 'location', 'owner_id', 'period_days', 'next_on', 'is_active'];

    protected function casts(): array
    {
        return ['next_on' => 'date', 'is_active' => 'boolean', 'period_days' => 'integer'];
    }
}
