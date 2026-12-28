<?php

namespace App\Services\Documents;

use App\Models\DocumentPlaceholder;
use App\Support\Documents\HtmlSanitizer;
use Illuminate\Support\Arr;

class PlaceholderRenderer
{
    private const TAG_PATTERN = '/\{\{\s*([a-z0-9_.]+)\s*\}\}/i';

    public function __construct(private HtmlSanitizer $sanitizer, private SafeFormulaEvaluator $calculator) {}

    /**
     * Applica i placeholder "calcolati" (calc_formula) al contesto, come i
     * ruoli Costo/Canone/Sconto/Totale del vecchio sistema: una formula
     * aritmetica che referenzia altri placeholder per chiave. Una formula
     * che non può essere calcolata (dati mancanti) viene semplicemente
     * saltata - se il placeholder risultante è required, la mancanza verrà
     * segnalata come sempre da render().
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function applyCalculations(array $context): array
    {
        $placeholders = DocumentPlaceholder::query()->where('is_active', true)->get();

        $variables = [];
        foreach ($placeholders as $placeholder) {
            $value = data_get($context, $placeholder->source);
            if (is_numeric($value)) {
                $variables[$placeholder->key] = (float) str_replace(',', '.', (string) $value);
            }
        }

        foreach ($placeholders as $placeholder) {
            if ($placeholder->calc_formula === null || $placeholder->calc_formula === '') {
                continue;
            }

            try {
                $result = $this->calculator->evaluate($placeholder->calc_formula, $variables);
            } catch (\InvalidArgumentException) {
                continue;
            }

            $variables[$placeholder->key] = $result;
            Arr::set($context, $placeholder->source, number_format($result, 2, ',', '.'));
        }

        return $context;
    }

    /**
     * Chiavi dei tag `{{chiave}}` presenti nel template.
     *
     * @return list<string>
     */
    public function tagsIn(string $template): array
    {
        preg_match_all(self::TAG_PATTERN, $template, $matches);

        return array_values(array_unique($matches[1]));
    }

    /**
     * Tag del template che non corrispondono a un placeholder attivo.
     *
     * @return list<string>
     */
    public function unknownTags(string $template): array
    {
        $known = DocumentPlaceholder::query()->where('is_active', true)->pluck('key')->all();

        return array_values(array_diff($this->tagsIn($template), $known));
    }

    /**
     * Sanitizza il template, poi sostituisce ogni tag con il valore (escapato)
     * letto dal contesto. Segnala in un'unica eccezione tutti i tag
     * sconosciuti e tutti i dati obbligatori mancanti.
     *
     * @param  array<string, mixed>  $context
     *
     * @throws MissingPlaceholderDataException
     */
    public function render(string $template, array $context): string
    {
        $html = $this->sanitizer->sanitize($template);
        $definitions = DocumentPlaceholder::query()->where('is_active', true)->get()->keyBy('key');

        $missing = [];
        $unknown = [];

        $rendered = preg_replace_callback(self::TAG_PATTERN, function (array $match) use ($definitions, $context, &$missing, &$unknown): string {
            $key = $match[1];
            $definition = $definitions->get($key);
            if ($definition === null) {
                $unknown[$key] = $key;

                return '';
            }

            $value = data_get($context, $definition->source);
            $value = is_scalar($value) ? trim((string) $value) : '';
            if ($value === '') {
                $value = (string) $definition->default_value;
            }
            if ($value === '' && $definition->is_required) {
                $missing[$key] = $key;
            }

            return e($value);
        }, $html);

        if ($missing !== [] || $unknown !== []) {
            throw new MissingPlaceholderDataException(array_values($missing), array_values($unknown));
        }

        return (string) $rendered;
    }
}
