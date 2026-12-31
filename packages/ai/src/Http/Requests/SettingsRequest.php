<?php

namespace Modules\Ai\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\Ai\Models\AiSetting;
use Modules\Ai\Support\Destination;
use Modules\Ai\Support\Provider;

class SettingsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'provider' => ['nullable', Rule::enum(Provider::class)],
            'url' => [
                'nullable', Rule::requiredIf(fn () => $this->chosen()?->fixedUrl() === null && $this->chosen() !== null),
                'string', 'max:255', 'url:http,https',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $parts = parse_url((string) $value) ?: [];
                    // 169.254.x.x sono gli indirizzi di servizio delle macchine virtuali.
                    if (isset($parts['user']) || isset($parts['pass']) || str_starts_with($parts['host'] ?? '', '169.254.')) {
                        $fail('Questo indirizzo non è ammesso.');
                    }
                },
            ],
            'model' => ['nullable', 'string', 'max:150', 'regex:/^[\w.:\/@\-]+$/'],
            'api_key' => ['nullable', 'string', 'max:500'],
            'remove_key' => ['boolean'],
            'timeout' => ['required', 'integer', 'min:10', 'max:600'],
            'instructions' => ['nullable', 'string', 'max:2000'],
            'external_consent' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['url' => 'indirizzo', 'model' => 'modello', 'api_key' => 'chiave', 'timeout' => 'tempo massimo', 'instructions' => 'indicazioni'];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $provider = $this->chosen();

            if ($provider === null || $validator->errors()->isNotEmpty()) {
                return;
            }

            if ($provider->needsKey() && blank($this->keyToSave())) {
                $validator->errors()->add('api_key', 'Scrivi la chiave del servizio.');
            }

            $destination = $this->destination();

            if ($destination->isExternal() && ! $this->boolean('external_consent')
                && AiSetting::current()->consented_destination !== $destination->identifier()) {
                $validator->errors()->add('external_consent', 'Con questo servizio i testi escono dal tuo server: serve la tua conferma.');
            }
        }];
    }

    public function chosen(): ?Provider
    {
        return Provider::tryFrom((string) $this->input('provider'));
    }

    public function destination(): ?Destination
    {
        return $this->chosen() === null ? null : new Destination(
            $this->chosen()->value,
            $this->chosen()->fixedUrl() === null ? $this->input('url') : null,
            (string) $this->input('model'),
        );
    }

    /**
     * La chiave salvata vale solo per il collegamento per cui è stata
     * scritta: cambiando servizio o indirizzo non viene mai riusata.
     */
    public function keyToSave(): ?string
    {
        if (filled($this->input('api_key'))) {
            return $this->input('api_key');
        }

        $saved = AiSetting::current();
        $sameDestination = $saved->destination() !== null && $this->destination() !== null
            && $saved->destination()->identifier() === $this->destination()->identifier();

        return $sameDestination && ! $this->boolean('remove_key') ? $saved->api_key : null;
    }
}
