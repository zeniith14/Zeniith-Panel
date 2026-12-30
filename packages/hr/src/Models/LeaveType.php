<?php

namespace Modules\Hr\Models;

use Illuminate\Database\Eloquent\Model;

class LeaveType extends Model
{
    protected $table = 'hr_leave_types';

    protected $fillable = ['code', 'name', 'unit', 'color', 'requires_approval', 'deducts_balance', 'is_active'];

    protected function casts(): array
    {
        return [
            'requires_approval' => 'boolean',
            'deducts_balance' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function unitLabel(): string
    {
        return $this->unit === 'hours' ? 'ore' : 'gg';
    }
}
