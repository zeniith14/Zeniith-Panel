<?php

namespace Modules\Accounting\Models;

use Illuminate\Database\Eloquent\Model;

class Bill extends Model
{
    protected $table = 'accounting_bills';

    protected $fillable = ['supplier', 'number', 'bill_date', 'due_date', 'net', 'tax', 'account_id', 'entry_id', 'payment_entry_id'];

    protected function casts(): array
    {
        return ['bill_date' => 'date', 'due_date' => 'date', 'net' => 'decimal:2', 'tax' => 'decimal:2'];
    }

    public function gross(): string
    {
        return bcadd((string) $this->net, (string) $this->tax, 2);
    }
}
