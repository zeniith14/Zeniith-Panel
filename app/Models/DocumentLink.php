<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DocumentLink extends Model
{
    protected $fillable = ['document_id', 'linkable_type', 'linkable_id'];
}
