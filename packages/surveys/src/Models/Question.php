<?php

namespace Modules\Surveys\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class Question extends Model
{
    public const TYPES = ['text' => 'Testo libero', 'single' => 'Scelta singola', 'multiple' => 'Scelta multipla', 'rating' => 'Voto da 1 a 5'];

    protected $table = 'survey_questions';

    protected $fillable = ['survey_id', 'label', 'type', 'options', 'is_required'];

    protected function casts(): array
    {
        return ['options' => 'array', 'is_required' => 'boolean'];
    }

    /** @return list<mixed> Regole di validazione della risposta. */
    public function rules(): array
    {
        $required = $this->is_required ? 'required' : 'nullable';

        return match ($this->type) {
            'single' => [$required, 'string', Rule::in($this->options ?? [])],
            'multiple' => [$required, 'array'],
            'rating' => [$required, 'integer', 'min:1', 'max:5'],
            default => [$required, 'string', 'max:3000'],
        };
    }
}
