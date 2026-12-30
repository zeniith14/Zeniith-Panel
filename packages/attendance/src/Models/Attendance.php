<?php

namespace Modules\Attendance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendance extends Model
{
    protected $fillable = ['user_id', 'check_in', 'check_out', 'note', 'edited_by_id'];

    protected function casts(): array
    {
        return ['check_in' => 'datetime', 'check_out' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Minuti lavorati; una timbratura aperta non conta. */
    public function minutes(): int
    {
        return $this->check_out === null ? 0 : (int) $this->check_in->diffInMinutes($this->check_out);
    }
}
