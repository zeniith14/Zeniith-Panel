<?php

namespace Modules\DaneaSync\Actions;

use App\Models\Customer;
use Modules\DaneaSync\Models\DaneaSyncCommand;
use Modules\DaneaSync\Models\DaneaSyncRun;
use App\Support\CustomerFolder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SyncDaneaCustomers
{
    public function __construct(private readonly CustomerFolder $folder) {}

    /**
     * Correzione (16/09/2026, code review Danea, "un record malformato
     * manda in rollback l'intera sincronizzazione, senza log per riga"):
     * prima l'intera sincronizzazione (tutti i clienti + l'archiviazione)
     * girava dentro UNA sola transazione - un solo cliente con un dato
     * inatteso (es. un campo mancante che l'app Danea non aveva mai
     * prodotto prima) faceva fallire l'intera transazione, annullando
     * anche l'aggiornamento corretto di tutti gli altri clienti nello
     * stesso lotto. Ogni cliente ha ora la propria transazione: un
     * fallimento resta isolato, registrato in `failed_rows` (per
     * diagnosticarlo senza dover scavare nei log applicativi) e la
     * sincronizzazione degli altri clienti continua comunque.
     *
     * @param  array<int, array{danea_code: string, danea_internal_id: int, profile: array<string, mixed>, sites?: array<int, array<string, mixed>>, contacts?: array<int, array<string, mixed>>}>  $rows
     * @param  array<int, string>  $excludedDaneaCodes
     * @return array{created: int, updated: int, excluded: int, archived: int, failed: int, total: int}
     */
    public function execute(
        array $rows,
        array $excludedDaneaCodes,
        string $sourceChecksum,
        ?int $syncCommandId = null,
    ): array {
        $created = 0;
        $updated = 0;
        $syncedAt = now();
        /** @var list<array{danea_code: string, context: string, error: string}> $failedRows */
        $failedRows = [];

        foreach ($rows as $row) {
            try {
                DB::transaction(function () use ($row, $syncedAt, &$created, &$updated): void {
                    $profile = $row['profile'];
                    $daneaCode = trim($row['danea_code']);

                    [$customer, $wasExisting] = $this->upsertCustomer($daneaCode, $profile, $row, $syncedAt);

                    $customer->daneaProfile()->updateOrCreate([], [
                        ...$profile,
                        'danea_internal_id' => $row['danea_internal_id'],
                        'danea_code' => $daneaCode,
                        'source_synced_at' => $syncedAt,
                    ]);

                    if (array_key_exists('sites', $row)) {
                        $this->syncSites($customer, $row['sites'], $syncedAt);
                    }

                    if (array_key_exists('contacts', $row)) {
                        $this->syncContacts($customer, $row['contacts'], $syncedAt);
                    }

                    $wasExisting ? $updated++ : $created++;
                });
            } catch (\Throwable $exception) {
                report($exception);
                $failedRows[] = [
                    'danea_code' => (string) ($row['danea_code'] ?? '?'),
                    'context' => 'sincronizzazione',
                    'error' => $exception->getMessage(),
                ];
            }
        }

        $normalizedExcludedCodes = collect($excludedDaneaCodes)
            ->map(fn (string $code): string => trim($code))
            ->filter()
            ->unique()
            ->values();

        $customersToArchive = Customer::query()
            ->whereIn('danea_code', $normalizedExcludedCodes)
            ->get();

        $archivedCount = 0;
        foreach ($customersToArchive as $customer) {
            try {
                DB::transaction(function () use ($customer, $syncedAt): void {
                    $customer->daneaProfile()->delete();
                    $customer->daneaContacts()->delete();
                    $customer->sites()
                        ->whereNotNull('danea_site_key')
                        ->update([
                            'status' => 'released',
                            'danea_excluded_at' => $syncedAt,
                        ]);
                    $customer->update([
                        'status' => 'archived',
                        'has_connectivity_services' => false,
                        'danea_extra1' => null,
                        'danea_excluded_at' => $syncedAt,
                    ]);

                    // Non una cancellazione del cliente (resta archiviato,
                    // con tutto il suo storico) - solo della cartella su
                    // disco, e solo se non contiene nulla: documenti
                    // caricati a mano non vanno persi solo perché il
                    // cliente è uscito da Danea.
                    $this->folder->deleteIfEmpty($customer);
                });
                $archivedCount++;
            } catch (\Throwable $exception) {
                report($exception);
                $failedRows[] = [
                    'danea_code' => (string) $customer->danea_code,
                    'context' => 'archiviazione',
                    'error' => $exception->getMessage(),
                ];
            }
        }

        $result = [
            'created' => $created,
            'updated' => $updated,
            'excluded' => $normalizedExcludedCodes->count(),
            'archived' => $archivedCount,
            'failed' => count($failedRows),
            'total' => $created + $updated,
        ];

        $syncRun = DaneaSyncRun::create([
            'status' => 'completed',
            'source_checksum' => $sourceChecksum,
            'received_count' => count($rows) + $normalizedExcludedCodes->count(),
            'created_count' => $created,
            'updated_count' => $updated,
            'excluded_count' => $normalizedExcludedCodes->count(),
            'archived_count' => $archivedCount,
            'failed_count' => count($failedRows),
            'failed_rows' => $failedRows === [] ? null : $failedRows,
            'completed_at' => $syncedAt,
        ]);

        if ($syncCommandId !== null) {
            DaneaSyncCommand::query()
                ->whereKey($syncCommandId)
                ->where('status', 'processing')
                ->update([
                    'danea_sync_run_id' => $syncRun->id,
                    'status' => 'completed',
                    'completed_at' => $syncedAt,
                ]);
        }

        return $result;
    }

    /**
     * @param  array<int, array<string, mixed>>  $sites
     */
    private function syncSites(Customer $customer, array $sites, Carbon $syncedAt): void
    {
        $legalSite = null;
        $receivedKeys = collect($sites)->pluck('danea_site_key');
        $orderedSites = collect($sites)->sortBy(fn (array $site): int => $site['type'] === 'legal' ? 0 : 1);

        foreach ($orderedSites as $siteData) {
            $site = $customer->sites()->firstOrNew([
                'danea_site_key' => $siteData['danea_site_key'],
            ]);
            $wasExcludedByDanea = $site->danea_excluded_at !== null;

            $site->fill([
                'site_type' => $siteData['type'],
                'danea_destination_id' => $this->nullableString($siteData['danea_destination_id'] ?? null),
                'danea_data' => $siteData['data'],
                'name' => trim($siteData['name']),
                'address' => $this->nullableString($siteData['address'] ?? null),
                'postal_code' => $this->nullableString($siteData['postal_code'] ?? null),
                'city' => $this->nullableString($siteData['city'] ?? null),
                'province' => $this->nullableString($siteData['province'] ?? null),
                'country' => $this->nullableString($siteData['country'] ?? null),
                'parent_id' => $siteData['type'] === 'legal' ? null : $legalSite?->id,
                'danea_synced_at' => $syncedAt,
                'danea_excluded_at' => null,
            ]);

            if (! $site->exists || $wasExcludedByDanea) {
                $site->status = 'active';
            }

            $site->save();

            if ($siteData['type'] === 'legal') {
                $legalSite = $site;
            }
        }

        $customer->sites()
            ->whereNotNull('danea_site_key')
            ->whereNotIn('danea_site_key', $receivedKeys)
            ->update([
                'status' => 'released',
                'danea_excluded_at' => $syncedAt,
            ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $contacts
     */
    private function syncContacts(Customer $customer, array $contacts, Carbon $syncedAt): void
    {
        $receivedKeys = collect($contacts)->pluck('danea_contact_key');

        foreach ($contacts as $contactData) {
            $customer->daneaContacts()->updateOrCreate(
                ['danea_contact_key' => $contactData['danea_contact_key']],
                [
                    'name' => $this->nullableString($contactData['name'] ?? null),
                    'is_admin_reference' => $contactData['is_admin_reference'],
                    'phone' => $this->nullableString($contactData['phone'] ?? null),
                    'mobile' => $this->nullableString($contactData['mobile'] ?? null),
                    'fax' => $this->nullableString($contactData['fax'] ?? null),
                    'email' => $this->nullableString($contactData['email'] ?? null),
                    'pec' => $this->nullableString($contactData['pec'] ?? null),
                    'notes' => $this->nullableString($contactData['notes'] ?? null),
                    'danea_data' => $contactData['data'],
                    'source_synced_at' => $syncedAt,
                ],
            );
        }

        $customer->daneaContacts()
            ->whereNotIn('danea_contact_key', $receivedKeys)
            ->delete();
    }

    /**
     * Bug reale trovato in code review il 14/09/2026: firstOrNew()+save()
     * non è atomico. Due sincronizzazioni concorrenti per lo stesso cliente
     * nuovo (es. lo script Python che rilancia dopo un timeout mentre la
     * prima richiesta sta ancora processando) potevano entrambe non trovare
     * il cliente esistente e provare a crearlo - senza un vincolo unique sul
     * database finivano per creare due righe con lo stesso danea_code.
     * Ora customers.danea_code ha un vincolo unique: se scatta la corsa,
     * una delle due chiamate a save() fallisce con un'eccezione dedicata,
     * che qui viene ritentata UNA volta sola (a quel punto l'altro processo
     * ha già fatto il commit, quindi il retry trova il cliente e fa un
     * update invece di un altro insert).
     *
     * @param  array<string, mixed>  $profile
     * @param  array{danea_code: string, danea_internal_id: int, profile: array<string, mixed>, sites?: array<int, array<string, mixed>>, contacts?: array<int, array<string, mixed>>}  $row
     * @return array{0: Customer, 1: bool}
     */
    private function upsertCustomer(string $daneaCode, array $profile, array $row, Carbon $syncedAt): array
    {
        $extra1 = $this->nullableString($profile['extra1'] ?? null);
        $email = $this->validEmailOrNull($profile['email'] ?? null);

        for ($attempt = 0; true; $attempt++) {
            $customer = Customer::query()->firstOrNew(['danea_code' => $daneaCode]);
            $wasExisting = $customer->exists;
            $wasExcludedByDanea = $customer->danea_excluded_at !== null;

            $customer->fill([
                'name' => trim($profile['name']),
                'vat_number' => $this->nullableString($profile['vat_number'] ?? null)
                    ?? $this->nullableString($profile['fiscal_code'] ?? null),
                'email' => $email ?? ($wasExisting ? $customer->email : null),
                'phone' => $this->nullableString($profile['phone'] ?? null)
                    ?? $this->nullableString($profile['mobile'] ?? null),
                'danea_internal_id' => $row['danea_internal_id'],
                'danea_extra1' => $extra1,
                'has_connectivity_services' => Str::upper($extra1 ?? '') === 'ZENIITH',
                'danea_synced_at' => $syncedAt,
                'danea_excluded_at' => null,
            ]);

            if (! $wasExisting || $wasExcludedByDanea) {
                $customer->status = 'active';
            }

            try {
                $customer->save();

                return [$customer, $wasExisting];
            } catch (UniqueConstraintViolationException $exception) {
                if ($attempt >= 1) {
                    throw $exception;
                }
            }
        }
    }

    private function nullableString(mixed $value): ?string
    {
        $normalized = trim((string) ($value ?? ''));

        return $normalized !== '' ? $normalized : null;
    }

    private function validEmailOrNull(mixed $value): ?string
    {
        $email = $this->nullableString($value);

        return $email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) !== false
            ? $email
            : null;
    }
}
