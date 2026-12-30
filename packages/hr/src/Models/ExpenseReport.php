<?php

namespace Modules\Hr\Models;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExpenseReport extends Model
{
    protected $table = 'hr_expense_reports';

    public const STATUSES = [
        'draft' => 'Bozza',
        'submitted' => 'Inviata',
        'approved' => 'Approvata',
        'rejected' => 'Rifiutata',
        'reimbursed' => 'Rimborsata',
    ];

    protected $fillable = [
        'code',
        'employee_id',
        'customer_id',
        'title',
        'period_from',
        'period_to',
        'total_amount',
        'status',
        'submitted_at',
        'approver_id',
        'decided_at',
        'decision_note',
        'reimbursed_at',
        'payment_reference',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'period_from' => 'date',
            'period_to' => 'date',
            'total_amount' => 'decimal:2',
            'submitted_at' => 'datetime',
            'decided_at' => 'datetime',
            'reimbursed_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ExpenseItem::class, 'expense_report_id')->orderBy('expense_date')->orderBy('id');
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'rejected'], true);
    }

    /** Totale rimborsabile al dipendente (solo spese sostenute personalmente). */
    public function reimbursableTotal(): string
    {
        return bcadd((string) $this->items()->where('payment_source', 'personal')->sum('amount'), '0', 2);
    }

    public function recalculateTotal(): void
    {
        $total = bcadd((string) $this->items()->sum('amount'), '0', 2);
        $this->update(['total_amount' => $total]);
    }
}
