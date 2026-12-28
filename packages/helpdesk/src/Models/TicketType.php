<?php

namespace Modules\Helpdesk\Models;

use Illuminate\Database\Eloquent\Model;

class TicketType extends Model
{
    protected $table = 'helpdesk_ticket_types';

    protected $fillable = ['name'];
}
