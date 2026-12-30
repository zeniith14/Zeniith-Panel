<?php

namespace Modules\Approvals\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApprovalRequest extends Model
{
    public const STATUSES = ['pending' => 'In attesa', 'approved' => 'Approvata', 'refused' => 'Rifiutata', 'withdrawn' => 'Ritirata'];

    protected $table = 'approval_requests';

    protected $fillable = ['approval_category_id', 'requester_id', 'approver_id', 'title', 'description', 'amount', 'status', 'answer', 'decided_at'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'decided_at' => 'datetime', 'requester_id' => 'integer', 'approver_id' => 'integer'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'approval_category_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }
}
