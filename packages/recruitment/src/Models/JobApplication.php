<?php

namespace Modules\Recruitment\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobApplication extends Model
{
    public const STAGES = ['new' => 'Nuova', 'screening' => 'Da valutare', 'interview' => 'Colloquio', 'offer' => 'Proposta', 'hired' => 'Assunta', 'refused' => 'Scartata'];

    protected $fillable = ['job_position_id', 'name', 'email', 'phone', 'message', 'stage', 'rating', 'notes', 'cv_disk', 'cv_path', 'cv_name', 'referrer_id'];

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referrer_id');
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(JobPosition::class, 'job_position_id');
    }
}
