<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Services\ZammadApiService;
use App\Support\Zammad\OrganizationMatcher;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Collegamento iniziale clienti -> Organizzazioni Zammad già esistenti, per
 * non creare duplicati (regole in OrganizationMatcher). Senza --apply è
 * solo una simulazione: non scrive né sul database né su Zammad. Con
 * --apply collega SOLO le corrispondenze esatte e quelle indicate a mano
 * con --map=ID_CLIENTE=ID_ORGANIZZAZIONE; non crea mai organizzazioni.
 */
#[Signature('zammad:link-organizations
    {--apply : Salva i collegamenti (senza, e solo una simulazione)}
    {--reset : Considera tutti i clienti, ignorando i collegamenti gia salvati (es. ID dello Zammad di prova)}
    {--map=* : Collegamento manuale ID_CLIENTE=ID_ORGANIZZAZIONE}')]
#[Description('Simula o esegue il collegamento dei clienti alle Organizzazioni Zammad esistenti, senza creare duplicati')]
class LinkZammadOrganizations extends Command
{
    public function handle(ZammadApiService $zammad): int
    {
        if (! $zammad->isConfigured()) {
            $this->error('Zammad non è configurato (ZAMMAD_URL/ZAMMAD_API_TOKEN mancanti).');

            return self::FAILURE;
        }

        $organizations = $zammad->organizationsOrNull();

        if ($organizations === null) {
            $this->error('Impossibile leggere le organizzazioni da Zammad: nessuna modifica fatta.');

            return self::FAILURE;
        }

        $manual = $this->manualMap();

        if ($manual === null) {
            return self::FAILURE;
        }

        $organizationsById = collect($organizations)->keyBy(fn (array $organization): int => (int) $organization['id']);
        $customers = Customer::query()
            ->when(! $this->option('reset'), fn ($query) => $query->whereNull('zammad_organization_id'))
            ->orderBy('name')
            ->get();

        $link = [];
        $review = [];
        $create = [];
        $usedOrganizationIds = [];

        foreach ($customers as $customer) {
            if (isset($manual[$customer->id])) {
                $organization = $organizationsById->get($manual[$customer->id]);

                if ($organization === null) {
                    $this->error("Organizzazione {$manual[$customer->id]} (per {$customer->name}) non esiste su Zammad.");

                    return self::FAILURE;
                }

                $link[$customer->id] = [$customer, (int) $organization['id'], $organization['name'], 'manuale'];
                $usedOrganizationIds[] = (int) $organization['id'];

                continue;
            }

            $matches = OrganizationMatcher::match($customer->name, $organizations);

            if (count($matches['exact']) === 1) {
                $organization = $matches['exact'][0];
                $link[$customer->id] = [$customer, (int) $organization['id'], $organization['name'], 'esatta'];
                $usedOrganizationIds[] = (int) $organization['id'];
            } elseif (count($matches['exact']) > 1) {
                $review[] = [$customer, 'PIU CORRISPONDENZE ESATTE', $matches['exact']];
            } elseif ($matches['similar'] !== []) {
                $review[] = [$customer, 'nome simile', $matches['similar']];
            } else {
                $create[] = $customer;
            }
        }

        // Due clienti sulla stessa organizzazione: se uno e stato scelto a
        // mano vince quello, gli altri restano da decidere; senza una
        // scelta manuale non si collega nessuno dei due.
        $duplicateTargets = array_keys(array_filter(array_count_values($usedOrganizationIds), fn (int $count): bool => $count > 1));
        $manualTargets = array_column(array_filter($link, fn (array $row): bool => $row[3] === 'manuale'), 1);

        foreach ($link as $customerId => [$customer, $organizationId, $organizationName, $rule]) {
            if (! in_array($organizationId, $duplicateTargets, true)) {
                continue;
            }

            if ($rule === 'manuale' || ! in_array($organizationId, $manualTargets, true)) {
                if ($rule === 'manuale') {
                    continue;
                }

                $review[] = [$customer, "STESSA ORGANIZZAZIONE di un altro cliente ({$organizationName})", []];
                unset($link[$customerId]);

                continue;
            }

            $review[] = [$customer, "ORGANIZZAZIONE GIA ASSEGNATA a mano a un altro cliente ({$organizationName})", []];
            unset($link[$customerId]);
        }

        $this->line('COLLEGATI ('.count($link).')');
        $this->table(['Cliente', 'Organizzazione Zammad', 'ID', 'Regola'], array_map(
            fn (array $row): array => [$row[0]->name, $row[2], $row[1], $row[3]],
            $link,
        ));

        $this->line('DA DECIDERE A MANO ('.count($review).') - usa --map=ID_CLIENTE=ID_ORGANIZZAZIONE');
        $this->table(['ID', 'Cliente', 'Motivo', 'Candidate su Zammad'], array_map(
            fn (array $row): array => [
                $row[0]->id,
                $row[0]->name,
                $row[1],
                collect($row[2])->map(fn (array $organization): string => "#{$organization['id']} {$organization['name']}")->implode('; '),
            ],
            $review,
        ));

        $this->line('NESSUNA CORRISPONDENZA - verrebbero creati come nuovi ('.count($create).')');
        $this->table(['ID', 'Cliente'], array_map(fn (Customer $customer): array => [$customer->id, $customer->name], $create));

        $linkedIds = array_merge(
            array_column($link, 1),
            Customer::query()->whereNotNull('zammad_organization_id')
                ->when($this->option('reset'), fn ($query) => $query->whereRaw('1 = 0'))
                ->pluck('zammad_organization_id')->map(fn ($id): int => (int) $id)->all(),
        );
        $unused = $organizationsById->reject(fn (array $organization, int $id): bool => in_array($id, $linkedIds, true));

        $this->line('ORGANIZZAZIONI ZAMMAD SENZA CLIENTE ('.$unused->count().') - se e un cliente sotto, usa --map');
        $this->table(['ID org', 'Nome su Zammad'], $unused->map(fn (array $organization): array => [$organization['id'], $organization['name']])->values()->all());

        if (! $this->option('apply')) {
            $this->info('Simulazione: nessuna modifica salvata. Rilancia con --apply per collegare.');

            return self::SUCCESS;
        }

        foreach ($link as [$customer, $organizationId]) {
            $customer->forceFill([
                'zammad_organization_id' => $organizationId,
                'zammad_synced_at' => now(),
            ])->saveQuietly();
        }

        if ($this->option('reset')) {
            Customer::query()
                ->whereNotNull('zammad_organization_id')
                ->whereNotIn('id', array_keys($link))
                ->update(['zammad_organization_id' => null, 'zammad_synced_at' => null]);
        }

        $this->info(count($link).' clienti collegati.');

        return self::SUCCESS;
    }

    /** @return array<int, int>|null */
    private function manualMap(): ?array
    {
        $map = [];

        foreach ((array) $this->option('map') as $pair) {
            if (! preg_match('/^(\d+)=(\d+)$/', (string) $pair, $found)) {
                $this->error("Valore --map non valido: {$pair} (atteso ID_CLIENTE=ID_ORGANIZZAZIONE).");

                return null;
            }

            $map[(int) $found[1]] = (int) $found[2];
        }

        return $map;
    }
}
