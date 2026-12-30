<?php

namespace Modules\Maintenance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MaintenanceRequest extends Model
{
    public const STAGES = ['new' => 'Nuova', 'in_progress' => 'In lavorazione', 'repaired' => 'Risolta', 'scrap' => 'Da rottamare'];

    public const CLOSED = ['repaired', 'scrap'];

    protected $table = 'maintenance_requests';

    protected $fillable = ['equipment_id', 'title', 'description', 'kind', 'stage', 'requester_id', 'assignee_id', 'scheduled_on', 'closed_at'];

    protected function casts(): array
    {
        return ['scheduled_on' => 'date', 'closed_at' => 'datetime'];
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }
}
