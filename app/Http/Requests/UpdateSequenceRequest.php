<?php

namespace App\Http\Requests;

use App\Enums\SequenceReset;
use App\Models\DocumentSequence;
use App\Support\Sequences\SequenceCode;
use App\Support\Sequences\SequenceDefinition;
use App\Support\Sequences\SequenceRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateSequenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function definition(): SequenceDefinition
    {
        $definition = app(SequenceRegistry::class)->all()[$this->route('key')] ?? null;
        abort_if($definition === null, 404);

        return $definition;
    }

    /** Ogni numerazione ha il suo modulo nella pagina: gli errori vanno nel modulo giusto. */
    public function sequenceErrorBag(): string
    {
        return 'sequence_'.$this->definition()->key;
    }

    protected function prepareForValidation(): void
    {
        $this->errorBag = $this->sequenceErrorBag();

        // "{SEQ:4}" è un altro modo di scrivere {SEQ} con 4 cifre.
        if (preg_match('/\{SEQ:(\d+)\}/', (string) $this->input('pattern'), $match) === 1) {
            $this->merge(['pattern' => str_replace($match[0], '{SEQ}', $this->input('pattern')), 'padding' => $match[1]]);
        }
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'prefix' => ['nullable', 'string', 'max:10', 'regex:/^[A-Za-z0-9][A-Za-z0-9\-\/._]*$/D'],
            'pattern' => ['required', 'string', 'max:60'],
            'padding' => ['required', 'integer', 'between:1,8'],
            'reset_policy' => ['required', Rule::enum(SequenceReset::class)],
            'next_number' => ['nullable', 'integer', 'between:1,99999999'],
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $error = $this->patternError($this->string('pattern')->toString(), $this->enum('reset_policy', SequenceReset::class));

            if ($error !== null) {
                $validator->errors()->add('pattern', $error);
            }
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'prefix.regex' => 'Il prefisso può contenere solo lettere, numeri e i segni - / . _',
            'prefix.max' => 'Il prefisso può avere al massimo 10 caratteri.',
            'pattern.required' => 'Scrivi il formato del codice.',
            'padding.between' => 'Le cifre vanno da 1 a 8.',
            'next_number.between' => 'Il prossimo numero va da 1 a 99.999.999.',
        ];
    }

    private function patternError(string $pattern, SequenceReset $reset): ?string
    {
        $hasYear = str_contains($pattern, '{YYYY}') || str_contains($pattern, '{YY}');

        if (substr_count($pattern, '{SEQ}') !== 1) {
            return 'Il formato deve contenere {SEQ} una volta sola: è il progressivo.';
        }
        if ($reset !== SequenceReset::Never && ! $hasYear) {
            return 'Se il progressivo riparte, il formato deve contenere l\'anno ({YYYY} o {YY}): altrimenti i codici si ripetono.';
        }
        if ($reset === SequenceReset::Monthly && ! str_contains($pattern, '{MM}')) {
            return 'Se il progressivo riparte ogni mese, il formato deve contenere anche {MM}.';
        }

        $longest = (new DocumentSequence(['prefix' => $this->input('prefix') ?? '', 'pattern' => $pattern, 'padding' => 8]))->codeFor(1);

        if (strlen($longest) > SequenceCode::MAX_LENGTH) {
            return 'Il codice risulterebbe troppo lungo: al massimo '.SequenceCode::MAX_LENGTH.' caratteri.';
        }
        if (preg_match(SequenceCode::PATTERN, $longest) !== 1) {
            return 'Il codice può contenere solo lettere, numeri e i segni - / . _, e deve iniziare e finire con una lettera o un numero.';
        }

        return null;
    }
}
