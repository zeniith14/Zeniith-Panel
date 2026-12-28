<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkOrderOperationTemplate extends Model
{
    protected $fillable = ['name', 'description', 'physical_tests', 'functional_tests', 'requires_customer_confirmation', 'is_active'];

    protected function casts(): array
    {
        return ['physical_tests' => 'array', 'functional_tests' => 'array', 'requires_customer_confirmation' => 'boolean', 'is_active' => 'boolean'];
    }

    public function materials(): HasMany
    {
        return $this->hasMany(WorkOrderOperationMaterial::class)->orderBy('position');
    }
}
