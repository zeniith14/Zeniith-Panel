<?php

namespace Modules\Talent\Models;

use Illuminate\Database\Eloquent\Model;

class Skill extends Model
{
    protected $table = 'talent_skills';

    protected $fillable = ['name'];
}
