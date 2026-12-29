<?php

namespace App\Support\CustomerExtensions;

use App\Models\Customer;
use App\Models\CustomerSite;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Ciò che un plugin aggiunge alle pagine dei clienti. Il plugin ridefinisce
 * solo i metodi che gli servono e si registra in CustomerExtensionRegistry:
 * se è spento, nelle pagine non resta traccia dei suoi campi.
 */
abstract class CustomerExtension
{
    /** Relazioni da caricare e altri vincoli dell'elenco clienti. */
    public function prepareList(Builder $query): void {}

    /** @return list<CustomerListColumn> */
    public function listColumns(): array
    {
        return [];
    }

    /** Segno accanto al nome del cliente nell'elenco. */
    public function nameBadge(Customer $customer): ?Htmlable
    {
        return null;
    }

    /** Aggiunge condizioni "or" alla ricerca clienti. */
    public function search(Builder $query, string $like): void {}

    /** @return array<string, string> Righe in più tra i dati principali, per etichetta. */
    public function details(Customer $customer): array
    {
        return [];
    }

    /**
     * Una sezione in più nella scheda cliente; null se l'utente non può vederla.
     *
     * @return array{key: string, label: string, count: int, view: string, data: array<string, mixed>}|null
     */
    public function tab(Customer $customer): ?array
    {
        return null;
    }

    /** Vista con i campi da aggiungere al modulo del cliente; riceve $customer. */
    public function formView(): ?string
    {
        return null;
    }

    /** @return array<string, mixed> Regole di validazione dei campi di formView(). */
    public function rules(?Customer $customer): array
    {
        return [];
    }

    /** @param array<string, mixed> $data Solo i campi dichiarati in rules(). */
    public function save(Customer $customer, array $data): void {}

    /** Nome del programma che gestisce la sede, se da qui non va modificata. */
    public function siteManager(CustomerSite $site): ?string
    {
        return null;
    }

    /** @return iterable<array{int, string}> Altri nomi con cui riconoscere un cliente: id cliente e nome. */
    public function names(): iterable
    {
        return [];
    }

    /** @return iterable<array{int, string}> Altri telefoni dei clienti: id cliente e numero. */
    public function phones(): iterable
    {
        return [];
    }
}
