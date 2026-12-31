<?php

namespace App\Support\Ai;

use App\Exceptions\AiUnavailable;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Un modello locale può impiegare minuti: la richiesta risponde subito, il
 * testo viene scritto dopo e la pagina torna a chiederlo. Così non scadono i
 * tempi massimi di nginx o di un proxy davanti al pannello.
 */
class BackgroundAnswer
{
    private const KEEP_MINUTES = 30;

    /**
     * @param  Closure(): string  $write
     * @return string Identificativo con cui ritirare la risposta.
     *
     * @throws AiUnavailable se l'utente ne ha già una in preparazione.
     */
    public function start(User $user, Closure $write): string
    {
        // Una per volta a testa: ogni richiesta occupa un processo del server.
        $lock = Cache::lock("ai-answer-user:{$user->id}", 15 * 60);

        if (! $lock->get()) {
            throw new AiUnavailable('Sto ancora preparando il testo precedente. Riprova tra poco.');
        }

        $id = (string) Str::uuid();
        $this->put($id, $user, ['status' => 'working']);

        defer(function () use ($id, $user, $write, $lock): void {
            try {
                $this->put($id, $user, ['status' => 'done', 'text' => Crypt::encryptString($write())]);
            } catch (AiUnavailable $exception) {
                $this->put($id, $user, ['status' => 'failed', 'message' => $exception->getMessage()]);
            } catch (Throwable $exception) {
                report($exception);
                $this->put($id, $user, ['status' => 'failed', 'message' => 'Non è stato possibile preparare il testo.']);
            } finally {
                $lock->release();
            }
        });

        return $id;
    }

    /**
     * @return array{status: 'working'|'done'|'failed', text?: string, message?: string}|null Null se non esiste o è di un altro utente.
     */
    public function find(string $id, User $user): ?array
    {
        $answer = Cache::get("ai-answer:{$id}");

        if ($answer === null || $answer['user_id'] !== $user->id) {
            return null;
        }

        unset($answer['user_id']);

        if (isset($answer['text'])) {
            $answer['text'] = Crypt::decryptString($answer['text']);
        }

        return $answer;
    }

    /** @param array<string, string> $answer */
    private function put(string $id, User $user, array $answer): void
    {
        Cache::put("ai-answer:{$id}", ['user_id' => $user->id, ...$answer], now()->addMinutes(self::KEEP_MINUTES));
    }
}
