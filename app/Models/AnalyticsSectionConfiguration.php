<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AnalyticsSectionConfiguration extends Model
{
    protected $fillable = ['customer_id', 'section_key', 'enabled'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }
}
