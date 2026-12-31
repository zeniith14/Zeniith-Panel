<?php

namespace Modules\Ai\Support;

use Illuminate\Support\Facades\Http;
use Modules\Ai\Models\AiSetting;

/**
 * I modelli disponibili si chiedono al servizio: quelli nuovi compaiono senza
 * aggiornare il pannello.
 */
class ModelCatalog
{
    /** @return list<string> */
    public function names(AiSetting $setting): array
    {
        $destination = $setting->destination();
        $provider = $destination->provider();
        $key = (string) $setting->api_key;
        $request = Http::timeout(15)->withoutRedirecting()->acceptJson();

        $request = match (true) {
            $provider === Provider::Anthropic => $request->withHeaders(['x-api-key' => $key, 'anthropic-version' => '2023-06-01']),
            $provider === Provider::Gemini => $request->withHeaders(['x-goog-api-key' => $key]),
            $key !== '' => $request->withToken($key),
            default => $request,
        };

        $path = $provider === Provider::Ollama ? '/api/tags' : '/models';
        $body = $request->get($destination->url().$path)->throw()->json();

        $names = match ($provider) {
            Provider::Ollama => array_column($body['models'] ?? [], 'name'),
            Provider::Gemini => array_map(
                fn (array $model): string => str_replace('models/', '', $model['name']),
                array_filter($body['models'] ?? [], fn (array $model): bool => in_array('generateContent', $model['supportedGenerationMethods'] ?? [], true)),
            ),
            default => array_column($body['data'] ?? [], 'id'),
        };

        sort($names);

        return array_values(array_filter($names, is_string(...)));
    }
}
