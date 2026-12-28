<?php

namespace Modules\DaneaSync\Models;

use App\Models\User;
use Database\Factories\DaneaSyncCommandFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DaneaSyncCommand extends Model
{
    /** @use HasFactory<DaneaSyncCommandFactory> */
    use HasFactory;

    protected $fillable = [
        'requested_by',
        'danea_sync_run_id',
        'status',
        'requested_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'requested_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function syncRun(): BelongsTo
    {
        return $this->belongsTo(DaneaSyncRun::class, 'danea_sync_run_id');
    }

    protected static function newFactory(): Factory
    {
        return DaneaSyncCommandFactory::new();
    }
}
