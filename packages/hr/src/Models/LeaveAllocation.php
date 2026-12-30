<?php

namespace Modules\Hr\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveAllocation extends Model
{
    protected $table = 'hr_leave_allocations';

    protected $fillable = ['employee_id', 'leave_type_id', 'year', 'allocated', 'note'];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'allocated' => 'decimal:2',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }
}
