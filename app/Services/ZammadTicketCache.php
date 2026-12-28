<?php

namespace App\Services;

use App\Support\Zammad\CachedZammadData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Cache locale stale-while-revalidate di ticket e metadati Zammad: se le API
 * non rispondono (timeout, errore TLS, 5xx) si serve l'ultima copia buona
 * segnalandola come "non aggiornata", invece di pagine vuote o errori 500.
 */
class ZammadTicketCache
{
    /** Entro questa soglia la copia locale è considerata fresca e l'API non viene interrogata. */
    public const FRESH_SECONDS = 60;

    /** Per quanto a lungo una copia resta utilizzabile come fallback. */
    private const RETENTION_DAYS = 7;

    public function __construct(private readonly ZammadApiService $zammad) {}

    public function tickets(int $page = 1): CachedZammadData
    {
        return $this->remember('zammad.cache.tickets.'.max(1, $page), fn () => $this->zammad->ticketsOrNull($page), []);
    }

    /**
     * Prima pagina di ticket già in cache, senza mai interrogare Zammad
     * (serve al menu, che compare su ogni pagina). Null se non c'è una copia.
     *
     * @return array<int, array<string, mixed>>|null
     */
    public function peekTickets(): ?array
    {
        return Cache::get('zammad.cache.tickets.1')['data'] ?? null;
    }

    /**
     * @return array<string, array<int, array<string, mixed>>>|null
     */
    public function peekMetadata(): ?array
    {
        return Cache::get('zammad.cache.metadata')['data'] ?? null;
    }

    public function metadata(): CachedZammadData
    {
        return $this->remember('zammad.cache.metadata', fn () => $this->zammad->metadataOrNull(), [
            'groups' => [], 'states' => [], 'priorities' => [], 'users' => [],
        ]);
    }

    /**
     * @param  callable(): (array<int|string, mixed>|null)  $fetch
     * @param  array<int|string, mixed>  $empty
     */
    private function remember(string $key, callable $fetch, array $empty): CachedZammadData
    {
        /** @var array{data: array<int|string, mixed>, fetched_at: string}|null $cached */
        $cached = Cache::get($key);
        $cachedAt = $cached !== null ? CarbonImmutable::parse($cached['fetched_at']) : null;

        if ($cached !== null && $cachedAt->diffInSeconds(now(), false) < self::FRESH_SECONDS) {
            return new CachedZammadData($cached['data'], $cachedAt, false, true);
        }

        try {
            $fresh = $fetch();
        } catch (Throwable) {
            $fresh = null;
        }

        if ($fresh !== null) {
            $now = CarbonImmutable::now();
            Cache::put($key, ['data' => $fresh, 'fetched_at' => $now->toIso8601String()], now()->addDays(self::RETENTION_DAYS));

            return new CachedZammadData($fresh, $now, false, true);
        }

        return $cached !== null
            ? new CachedZammadData($cached['data'], $cachedAt, true, true)
            : CachedZammadData::unavailable($empty);
    }
}
