<?php

namespace App\Models;

use Database\Factories\CustomerFolderPermissionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerFolderPermission extends Model
{
    /** @use HasFactory<CustomerFolderPermissionFactory> */
    use HasFactory;

    protected $fillable = ['folder_item_id', 'grantee_type', 'grantee_id', 'level', 'granted_by'];

    public function folderItem(): BelongsTo
    {
        return $this->belongsTo(CustomerFolderItem::class);
    }

    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by');
    }
}
