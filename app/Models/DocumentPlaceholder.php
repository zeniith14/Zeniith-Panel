<?php

namespace App\Models;

use App\Enums\PlaceholderCategory;
use Illuminate\Database\Eloquent\Model;

class DocumentPlaceholder extends Model
{
    protected $fillable = ['key', 'category', 'label', 'source', 'default_value', 'calc_formula', 'is_required', 'is_manual', 'is_active'];

    protected function casts(): array
    {
        return [
            'category' => PlaceholderCategory::class,
            'is_required' => 'boolean',
            'is_manual' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
