<?php

namespace Modules\Accounting\Models;

use Illuminate\Database\Eloquent\Model;

class Account extends Model
{
    public const TYPES = ['asset' => 'Attività', 'liability' => 'Passività', 'equity' => 'Patrimonio netto', 'income' => 'Ricavi', 'expense' => 'Costi'];

    protected $table = 'accounting_accounts';

    protected $fillable = ['code', 'name', 'type', 'role', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
