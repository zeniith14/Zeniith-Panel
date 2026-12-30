<?php

namespace Modules\Hr\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Employee extends Model
{
    protected $table = 'hr_employees';

    public const CONTRACT_TYPES = [
        'permanent' => 'Tempo indeterminato',
        'fixed_term' => 'Tempo determinato',
        'apprenticeship' => 'Apprendistato',
        'contractor' => 'Collaborazione / P.IVA',
        'internship' => 'Stage / Tirocinio',
    ];

    public const STATUSES = [
        'active' => 'Attivo',
        'on_leave' => 'In aspettativa',
        'terminated' => 'Cessato',
    ];

    protected $fillable = [
        'code',
        'user_id',
        'department_id',
        'manager_id',
        'first_name',
        'last_name',
        'email',
        'phone',
        'fiscal_code',
        'job_title',
        'contract_type',
        'hired_at',
        'terminated_at',
        'weekly_hours',
        'annual_leave_days',
        'annual_rol_hours',
        'iban',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'hired_at' => 'date',
            'terminated_at' => 'date',
            'weekly_hours' => 'decimal:2',
            'annual_leave_days' => 'decimal:2',
            'annual_rol_hours' => 'decimal:2',
        ];
    }

    public function fullName(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(self::class, 'manager_id');
    }

    public function directReports(): HasMany
    {
        return $this->hasMany(self::class, 'manager_id');
    }

    public function leaveAllocations(): HasMany
    {
        return $this->hasMany(LeaveAllocation::class, 'employee_id');
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class, 'employee_id')->orderByDesc('start_date');
    }

    public function expenseReports(): HasMany
    {
        return $this->hasMany(ExpenseReport::class, 'employee_id')->orderByDesc('id');
    }

    /**
     * Calcola il saldo per un tipo di assenza in un anno: assegnati, usati (approvati), in attesa, residui.
     *
     * @return array{allocated: float, used: float, pending: float, remaining: float}
     */
    public function leaveBalance(LeaveType $type, int $year): array
    {
        $allocation = $this->leaveAllocations()
            ->where('leave_type_id', $type->id)
            ->where('year', $year)
            ->first();

        $allocated = $allocation !== null
            ? (float) $allocation->allocated
            : match ($type->code) {
                'ferie' => (float) $this->annual_leave_days,
                'rol' => (float) $this->annual_rol_hours,
                default => 0.0,
            };

        $used = (float) $this->leaveRequests()
            ->where('leave_type_id', $type->id)
            ->where('status', 'approved')
            ->whereYear('start_date', $year)
            ->sum('quantity');

        $pending = (float) $this->leaveRequests()
            ->where('leave_type_id', $type->id)
            ->where('status', 'pending')
            ->whereYear('start_date', $year)
            ->sum('quantity');

        return [
            'allocated' => $allocated,
            'used' => $used,
            'pending' => $pending,
            'remaining' => round($allocated - $used, 2),
        ];
    }
}
