<?php

namespace Modules\Quality\Models;

use Illuminate\Database\Eloquent\Model;

class Point extends Model
{
    protected $table = 'quality_points';

    protected $fillable = ['name', 'catalog_item_id', 'instructions', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'catalog_item_id' => 'integer'];
    }
}
