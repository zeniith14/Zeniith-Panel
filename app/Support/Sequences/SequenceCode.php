<?php

namespace App\Support\Sequences;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/** Regole per un codice scritto a mano: solo caratteri sicuri e mai uno già usato. */
final class SequenceCode
{
    public const MAX_LENGTH = 30;

    /** Lettere, numeri e - / . _, senza spazi: il codice finisce in oggetti email e nomi di file. */
    public const PATTERN = '/^[A-Za-z0-9](?:[A-Za-z0-9\-\/._]*[A-Za-z0-9])?$/D';

    /**
     * @param  class-string<Model>  $model
     * @return list<ValidationRule|Unique|string>
     */
    public static function rules(string $model, string $column, ?Model $ignore = null): array
    {
        return ['string', 'max:'.self::MAX_LENGTH, 'regex:'.self::PATTERN, Rule::unique($model, $column)->ignore($ignore)];
    }

    /** @return array<string, string> */
    public static function messages(string $field): array
    {
        return [
            "{$field}.max" => 'Il codice può avere al massimo '.self::MAX_LENGTH.' caratteri.',
            "{$field}.regex" => 'Il codice può contenere solo lettere, numeri e i segni - / . _, e deve iniziare e finire con una lettera o un numero.',
            "{$field}.unique" => 'Questo codice è già usato.',
        ];
    }
}
