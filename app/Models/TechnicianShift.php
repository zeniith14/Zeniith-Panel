<?php

namespace App\Models;

use Database\Factories\TechnicianShiftFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TechnicianShift extends Model
{
    /** @use HasFactory<TechnicianShiftFactory> */
    use HasFactory;

    protected $fillable = ['user_id', 'started_at', 'signature', 'presence_photo_path'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
