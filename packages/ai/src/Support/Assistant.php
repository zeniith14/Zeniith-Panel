<?php

namespace Modules\Ai\Support;

use App\Contracts\AiAssistant;
use App\Exceptions\AiUnavailable;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;
use Laravel\Ai\AiManager;
use Laravel\Ai\AnonymousAgent;
use Laravel\Ai\Exceptions\InsufficientCreditsException;
use Laravel\Ai\Exceptions\ProviderConnectionException;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Modules\Ai\Models\AiRequest;
use Modules\Ai\Models\AiSetting;
use Throwable;

/**
 * Usa solo ciò che un amministratore ha salvato dal pannello: nessuna chiave
 * viene letta da .env o dalla configurazione.
 */
class Assistant implements AiAssistant
{
    /** Un modello piccolo su CPU regge poco testo. */
    private const LOCAL_LIMIT = 6000;

    private const EXTERNAL_LIMIT = 24000;

    public function __construct(private readonly AiManager $ai, private readonly Redactor $redactor) {}

    public function isReady(): bool
    {
        return ! config('demo.enabled') && AiSetting::current()->isUsable();
    }

    public function write(string $instructions, string $material, string $feature, User $user, ?Model $record = null): string
    {
        $setting = AiSetting::current();

        if (config('demo.enabled') || ! $setting->isUsable()) {
            throw new AiUnavailable('L’intelligenza artificiale non è configurata.');
        }

        $destination = $setting->destination();
        $external = $destination->isExternal();

        if ($external) {
            $material = $this->redactor->redact($material);
        }
        $material = $this->shorten($material, $external ? self::EXTERNAL_LIMIT : self::LOCAL_LIMIT);

        if (filled($setting->instructions)) {
            $instructions .= "\n\nIndicazioni dell’azienda:\n".$setting->instructions;
        }

        $started = hrtime(true);
        $succeeded = false;

        try {
            $text = $this->ask($setting, $instructions, $material);
            $succeeded = true;

            return $text;
        } finally {
            AiRequest::query()->create([
                'user_id' => $user->id,
                'feature' => $feature,
                'provider' => $setting->provider,
                'model' => $setting->model,
                'external' => $external,
                'record_type' => $record?->getMorphClass(),
                'record_id' => $record?->getKey(),
                'characters' => mb_strlen($material),
                'succeeded' => $succeeded,
                'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
            ]);
        }
    }

    /**
     * Una richiesta al modello, senza registro né controlli sui dati: la usa
     * anche la prova del collegamento, che non manda dati del pannello.
     *
     * @throws AiUnavailable
     */
    public function ask(AiSetting $setting, string $instructions, string $material): string
    {
        $destination = $setting->destination();
        $config = [
            'driver' => $setting->provider,
            'key' => (string) $setting->api_key,
            'url' => $destination->url(),
            // OpenAI altrimenti conserva le conversazioni sui propri server.
            'store' => false,
        ];

        set_time_limit($setting->timeout + 30);

        try {
            $provider = $this->ai->build(['name' => 'panel_'.hash('xxh128', serialize($config)), ...$config]);

            $text = trim((new AnonymousAgent($instructions, [], []))
                ->prompt($material, provider: $provider->name(), model: $setting->model, timeout: $setting->timeout)
                ->text);
        } catch (Throwable $exception) {
            throw $this->explain($exception);
        }

        // Alcuni modelli locali premettono il proprio ragionamento.
        $text = trim((string) preg_replace('/<think>.*?<\/think>/s', '', $text));

        return $text !== '' ? $text : throw new AiUnavailable('Il modello non ha scritto nulla. Riprova o scegli un altro modello.');
    }

    /** Tiene l'inizio (la richiesta) e la fine (gli ultimi messaggi). */
    private function shorten(string $text, int $limit): string
    {
        if (mb_strlen($text) <= $limit) {
            return $text;
        }

        $head = intdiv($limit, 3);

        return mb_substr($text, 0, $head)."\n[…]\n".mb_substr($text, -($limit - $head));
    }

    /** La risposta del servizio non arriva all'utente: può contenere di tutto. */
    public function explain(Throwable $exception): AiUnavailable
    {
        $status = $exception instanceof RequestException ? $exception->response?->status() : null;
        Log::warning('Richiesta all’IA non riuscita', ['errore' => $exception::class, 'stato' => $status]);

        return new AiUnavailable(match (true) {
            $exception instanceof ProviderConnectionException, $exception instanceof ConnectionException => 'Il modello non risponde: controlla l’indirizzo, che il servizio sia acceso e il tempo massimo di attesa.',
            $exception instanceof InsufficientCreditsException => 'Il servizio dice che il credito è finito.',
            $exception instanceof RateLimitedException => 'Troppe richieste al servizio. Riprova tra qualche minuto.',
            $exception instanceof ProviderOverloadedException => 'Il servizio è sovraccarico. Riprova tra poco.',
            $status === 401, $status === 403 => 'Il servizio ha rifiutato la chiave.',
            $status === 404 => 'Modello o indirizzo non trovato.',
            default => 'Il modello non ha completato la richiesta. Controlla la configurazione.',
        }, previous: $exception);
    }
}
