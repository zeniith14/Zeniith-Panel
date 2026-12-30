<?php

namespace Modules\Hr\Models;

use Illuminate\Database\Eloquent\Model;

class ExpenseCategory extends Model
{
    protected $table = 'hr_expense_categories';

    protected $fillable = ['code', 'name', 'default_rate', 'is_active'];

    protected function casts(): array
    {
        return [
            'default_rate' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }
}
