<?php

namespace Modules\Fleet\Models;

use Illuminate\Database\Eloquent\Model;

class Service extends Model
{
    protected $table = 'fleet_services';

    protected $fillable = ['vehicle_id', 'performed_on', 'description', 'cost', 'odometer'];

    protected function casts(): array
    {
        return ['performed_on' => 'date', 'cost' => 'decimal:2'];
    }
}
