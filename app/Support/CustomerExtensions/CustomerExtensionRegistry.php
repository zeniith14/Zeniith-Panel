<?php

namespace App\Support\CustomerExtensions;

use App\Models\Customer;
use App\Models\CustomerSite;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Collection;

/** Le estensioni dei clienti registrate dai plugin attivi. */
final class CustomerExtensionRegistry
{
    /** @var array<class-string<CustomerExtension>, true> */
    private array $extensions = [];

    public function __construct(private readonly Container $container) {}

    /** @param class-string<CustomerExtension> $extension */
    public function register(string $extension): void
    {
        $this->extensions[$extension] = true;
    }

    /** @return Collection<int, CustomerExtension> */
    public function all(): Collection
    {
        return collect(array_keys($this->extensions))->map(fn (string $extension): CustomerExtension => $this->container->make($extension));
    }

    /** @return Collection<string, CustomerListColumn> */
    public function listColumns(): Collection
    {
        return $this->all()->flatMap(fn (CustomerExtension $extension): array => $extension->listColumns())->keyBy('key');
    }

    /** @return Collection<int, array{key: string, label: string, count: int, view: string, data: array<string, mixed>}> */
    public function tabs(Customer $customer): Collection
    {
        return $this->all()->map(fn (CustomerExtension $extension): ?array => $extension->tab($customer))->filter()->values();
    }

    /** @return array<string, string> */
    public function details(Customer $customer): array
    {
        return $this->all()->mapWithKeys(fn (CustomerExtension $extension): array => $extension->details($customer))->all();
    }

    /** @return array<string, mixed> */
    public function rules(?Customer $customer): array
    {
        return $this->all()->mapWithKeys(fn (CustomerExtension $extension): array => $extension->rules($customer))->all();
    }

    /** @param array<string, mixed> $data */
    public function save(Customer $customer, array $data): void
    {
        $this->all()->each(fn (CustomerExtension $extension) => $extension->save(
            $customer,
            array_intersect_key($data, $extension->rules($customer)),
        ));
    }

    public function siteManager(CustomerSite $site): ?string
    {
        return $this->all()->map(fn (CustomerExtension $extension): ?string => $extension->siteManager($site))->first(fn (?string $name): bool => $name !== null);
    }
}
