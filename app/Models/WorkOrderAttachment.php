<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkOrderAttachment extends Model
{
    protected $fillable = ['work_order_id', 'work_order_note_id', 'work_order_field_event_id', 'customer_folder_item_id', 'uploaded_by_id', 'path', 'original_name', 'mime_type', 'size_bytes'];

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function note(): BelongsTo
    {
        return $this->belongsTo(WorkOrderNote::class, 'work_order_note_id');
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_id');
    }

    public function folderItem(): BelongsTo
    {
        return $this->belongsTo(CustomerFolderItem::class, 'customer_folder_item_id');
    }
}
