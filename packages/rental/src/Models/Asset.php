<?php

namespace Modules\Rental\Models;

use App\Models\TaxRate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Asset extends Model
{
    protected $table = 'rental_assets';

    protected $fillable = ['name', 'serial', 'daily_price', 'deposit', 'tax_rate_id', 'is_active'];

    protected function casts(): array
    {
        return ['daily_price' => 'decimal:2', 'deposit' => 'decimal:2', 'is_active' => 'boolean', 'tax_rate_id' => 'integer'];
    }

    public function taxRate(): BelongsTo
    {
        return $this->belongsTo(TaxRate::class);
    }
}
