<?php

namespace App\Support\CustomerRecord\Sources;

use App\Models\Customer;
use App\Models\RecordActivity;
use App\Models\RecordChange;
use App\Models\User;
use App\Support\CustomerRecord\CustomerEvent;
use App\Support\CustomerRecord\CustomerRecordSource;

/** Attività completate, modifiche ai dati e creazione del cliente. Le note le aggiunge CustomerRecordController. */
final class CustomerDataSource implements CustomerRecordSource
{
    private const FIELD_LABELS = ['code' => 'Codice', 'name' => 'Nome', 'vat_number' => 'Partita IVA', 'email' => 'Email', 'phone' => 'Telefono', 'status' => 'Stato'];

    private const STATUS_LABELS = ['active' => 'Attivo', 'suspended' => 'Sospeso', 'archived' => 'Archiviato'];

    public function permission(): ?string
    {
        return null;
    }

    public function counters(Customer $customer, User $user): array
    {
        return [];
    }

    public function events(Customer $customer, User $user, int $limit): iterable
    {
        yield from $customer->activities()->whereNotNull('completed_at')->with('completedBy:id,name')->latest('completed_at')->limit($limit)->get()
            ->map(fn (RecordActivity $activity): CustomerEvent => new CustomerEvent(
                key: "activity-{$activity->id}",
                icon: 'check',
                title: 'Attività completata',
                at: $activity->completed_at,
                text: (RecordActivity::TYPES[$activity->type] ?? $activity->type).': '.$activity->summary,
                author: $activity->completedBy?->name,
            ));

        yield from $customer->fieldChanges()->with('user:id,name')->latest('id')->limit($limit)->get()
            ->map(fn (RecordChange $change): CustomerEvent => new CustomerEvent(
                key: "change-{$change->id}",
                icon: 'edit',
                title: 'Dati modificati',
                at: $change->created_at,
                text: collect($change->fields)->map(fn (array $values, string $field): string => $this->describe($field, ...$values))->implode('; '),
                author: $change->user?->name ?? 'Aggiornamento automatico',
            ));

        if ($customer->created_at !== null) {
            yield new CustomerEvent(key: 'customer-created', icon: 'users', title: 'Cliente creato', at: $customer->created_at);
        }
    }

    private function describe(string $field, ?string $from, ?string $to): string
    {
        $label = self::FIELD_LABELS[$field] ?? $field;
        [$from, $to] = array_map(fn (?string $value): ?string => $field === 'status' ? (self::STATUS_LABELS[$value] ?? $value) : $value, [$from, $to]);

        return match (true) {
            blank($from) => "{$label}: {$to}",
            blank($to) => "{$label} rimosso ({$from})",
            default => "{$label} da {$from} a {$to}",
        };
    }
}
