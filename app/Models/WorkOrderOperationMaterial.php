<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkOrderOperationMaterial extends Model
{
    protected $fillable = ['work_order_operation_template_id', 'name', 'quantity', 'is_required', 'position'];

    protected function casts(): array
    {
        return ['is_required' => 'boolean'];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(WorkOrderOperationTemplate::class, 'work_order_operation_template_id');
    }
}
