<?php

namespace Modules\Fleet\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Deadline extends Model
{
    public const KINDS = ['insurance' => 'Assicurazione', 'inspection' => 'Revisione', 'tax' => 'Bollo', 'lease' => 'Noleggio o leasing', 'service' => 'Tagliando', 'other' => 'Altro'];

    protected $table = 'fleet_deadlines';

    protected $fillable = ['vehicle_id', 'kind', 'due_on', 'repeat_months', 'done_on'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'done_on' => 'date'];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }
}
