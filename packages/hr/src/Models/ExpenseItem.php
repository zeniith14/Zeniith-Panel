<?php

namespace Modules\Hr\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExpenseItem extends Model
{
    protected $table = 'hr_expense_items';

    public const PAYMENT_SOURCES = [
        'personal' => 'Anticipata dal dipendente (da rimborsare)',
        'company_card' => 'Carta aziendale',
    ];

    protected $fillable = [
        'expense_report_id',
        'category_id',
        'expense_date',
        'description',
        'amount',
        'payment_source',
        'receipt_path',
        'receipt_name',
    ];

    protected function casts(): array
    {
        return [
            'expense_date' => 'date',
            'amount' => 'decimal:2',
        ];
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(ExpenseReport::class, 'expense_report_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'category_id');
    }
}
