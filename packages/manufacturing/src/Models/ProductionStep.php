<?php

namespace Modules\Manufacturing\Models;

use Illuminate\Database\Eloquent\Model;

class ProductionStep extends Model
{
    protected $table = 'manufacturing_order_steps';

    protected $fillable = ['production_id', 'name', 'done_by_id', 'done_at'];

    protected function casts(): array
    {
        return ['done_at' => 'datetime'];
    }
}
