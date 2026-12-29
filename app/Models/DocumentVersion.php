<?php

namespace App\Models;

use App\Enums\DocumentVersionStatus;
use App\Models\Concerns\HasDocumentLines;
use Database\Factories\DocumentVersionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentVersion extends Model
{
    /** @use HasFactory<DocumentVersionFactory> */
    use HasDocumentLines, HasFactory;

    protected $fillable = [
        'document_id',
        'version_number',
        'status',
        'path',
        'customer_folder_item_id',
        'checksum',
        'size_bytes',
        'work_order_id',
        'generated_by_id',
        'generated_at',
        'parameters',
        'billing_snapshot',
        'voided_by_id',
        'voided_at',
        'void_reason',
        'disk',
    ];

    protected function casts(): array
    {
        return [
            'status' => DocumentVersionStatus::class,
            'generated_at' => 'datetime',
            'voided_at' => 'datetime',
            'parameters' => 'array',
            'billing_snapshot' => 'array',
        ];
    }

    /** Il disco su cui sta il file. */
    public function storageDisk(): string
    {
        return $this->disk ?? 'local';
    }

    public function extension(): string
    {
        return pathinfo($this->path, PATHINFO_EXTENSION) ?: 'pdf';
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function folderItem(): BelongsTo
    {
        return $this->belongsTo(CustomerFolderItem::class, 'customer_folder_item_id');
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function generatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by_id');
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by_id');
    }
}
