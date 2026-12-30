<?php

namespace Modules\Approvals\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Category extends Model
{
    protected $table = 'approval_categories';

    protected $fillable = ['name', 'approver_id', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'approver_id' => 'integer'];
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }
}
