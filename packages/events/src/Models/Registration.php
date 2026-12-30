<?php

namespace Modules\Events\Models;

use Illuminate\Database\Eloquent\Model;

class Registration extends Model
{
    public const STATUSES = ['registered' => 'Iscritta', 'attended' => 'Presente', 'cancelled' => 'Annullata'];

    protected $table = 'event_registrations';

    protected $fillable = ['event_id', 'name', 'email', 'phone', 'status'];
}
