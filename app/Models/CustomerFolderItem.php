<?php

namespace App\Models;

use Database\Factories\CustomerFolderItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CustomerFolderItem extends Model
{
    /** @use HasFactory<CustomerFolderItemFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'customer_id', 'parent_id', 'type', 'name', 'normalized_name', 'active_name',
        'work_order_id',
        'is_root', 'root_marker', 'disk_filename', 'mime_type', 'size_bytes',
        'original_extension', 'created_by', 'deleted_by',
    ];

    protected function casts(): array
    {
        return ['is_root' => 'boolean', 'root_marker' => 'boolean', 'size_bytes' => 'integer'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function parentWithTrashed(): BelongsTo
    {
        return $this->parent()->withTrashed();
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function childrenWithTrashed(): HasMany
    {
        return $this->children()->withTrashed();
    }

    public function permissions(): HasMany
    {
        return $this->hasMany(CustomerFolderPermission::class, 'folder_item_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function deleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    public function isFolder(): bool
    {
        return $this->type === 'folder';
    }

    public function isFile(): bool
    {
        return $this->type === 'file';
    }

    /** @return list<CustomerFolderItem> */
    public function breadcrumb(): array
    {
        $trail = [];
        $node = $this;
        $visited = [];

        while ($node !== null && ! $node->is_root && ! isset($visited[$node->id])) {
            $visited[$node->id] = true;
            array_unshift($trail, $node);
            $node = $node->parent;
        }

        return $trail;
    }
}
