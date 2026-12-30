<?php

namespace Modules\Surveys\Models;

use Illuminate\Database\Eloquent\Model;

/** Le risposte sono anonime: non si salva chi ha risposto. */
class Response extends Model
{
    protected $table = 'survey_responses';

    protected $fillable = ['survey_id', 'answers'];

    protected function casts(): array
    {
        return ['answers' => 'array'];
    }
}
