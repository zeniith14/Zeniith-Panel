<?php

namespace App\Support\CustomerRecord;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Collection;

/** Raccoglie contatori ed eventi della scheda cliente da core e plugin. */
final class CustomerRecordRegistry
{
    /** @var array<class-string<CustomerRecordSource>, true> */
    private array $sources = [];

    public function __construct(private readonly Container $container) {}

    /** @param class-string<CustomerRecordSource> $source */
    public function register(string $source): void
    {
        $this->sources[$source] = true;
    }

    /** @return Collection<int, CustomerCounter> */
    public function counters(Customer $customer, User $user): Collection
    {
        return $this->collect($user, fn (CustomerRecordSource $source): array => $source->counters($customer, $user))
            ->sortBy('order')
            ->values();
    }

    /** @return Collection<int, CustomerEvent> */
    public function events(Customer $customer, User $user, int $limit): Collection
    {
        return $this->collect($user, fn (CustomerRecordSource $source): iterable => $source->events($customer, $user, $limit))
            ->sortByDesc(fn (CustomerEvent $event): int => $event->at->getTimestamp())
            ->take($limit)
            ->values();
    }

    /**
     * Un plugin che va in errore non deve rendere irraggiungibile il cliente:
     * l'errore finisce nei log e la scheda mostra il resto.
     *
     * @template T
     *
     * @param  callable(CustomerRecordSource): iterable<T>  $callback
     * @return Collection<int, T>
     */
    private function collect(User $user, callable $callback): Collection
    {
        return collect(array_keys($this->sources))
            ->map(fn (string $source): CustomerRecordSource => $this->container->make($source))
            ->filter(fn (CustomerRecordSource $source): bool => $source->permission() === null || $user->can($source->permission()))
            // Senza chiavi: più "yield from" nella stessa fonte ripartono da 0 e si sovrascriverebbero.
            ->flatMap(fn (CustomerRecordSource $source): array => rescue(fn (): array => iterator_to_array($callback($source), false), []))
            ->values();
    }
}
