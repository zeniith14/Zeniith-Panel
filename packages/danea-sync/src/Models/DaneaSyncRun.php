<?php

namespace Modules\DaneaSync\Models;

use Database\Factories\DaneaSyncRunFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DaneaSyncRun extends Model
{
    /** @use HasFactory<DaneaSyncRunFactory> */
    use HasFactory;

    protected $fillable = [
        'status',
        'source_checksum',
        'received_count',
        'created_count',
        'updated_count',
        'excluded_count',
        'archived_count',
        'failed_count',
        'failed_rows',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'failed_rows' => 'array',
            'completed_at' => 'datetime',
        ];
    }

    protected static function newFactory(): Factory
    {
        return DaneaSyncRunFactory::new();
    }
}
