<?php

namespace Tests\Feature;

use App\Models\Customer;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Modules\DaneaSync\Actions\SyncDaneaCustomers;
use Modules\DaneaSync\Models\DaneaSyncRun;
use Modules\DaneaSync\Support\DaneaLink;
use Tests\TestCase;

class SyncDaneaCustomersTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function customerRow(string $daneaCode, string $name = 'Cliente Test'): array
    {
        return [
            'danea_code' => $daneaCode,
            'danea_internal_id' => 1,
            'profile' => [
                'name' => $name,
                'email' => 'cliente@example.test',
                'is_customer' => true,
                'is_supplier' => false,
                'default_withholding_tax' => false,
                'send_documents_by_email' => true,
                'temporary_deleted' => false,
            ],
        ];
    }

    public function test_it_creates_a_new_customer(): void
    {
        $action = app(SyncDaneaCustomers::class);

        $result = $action->execute([$this->customerRow('C001')], [], str_repeat('a', 64));

        $this->assertSame(1, $result['created']);
        $this->assertSame(0, $result['updated']);
        $this->assertSame('Cliente Test', DaneaLink::query(Customer::class)->where('external_code', 'C001')->sole()->entity->name);
    }

    public function test_it_updates_an_existing_customer_instead_of_duplicating_it(): void
    {
        $action = app(SyncDaneaCustomers::class);
        $action->execute([$this->customerRow('C002', 'Nome Vecchio')], [], str_repeat('a', 64));

        $result = $action->execute([$this->customerRow('C002', 'Nome Nuovo')], [], str_repeat('b', 64));

        $this->assertSame(0, $result['created']);
        $this->assertSame(1, $result['updated']);
        $this->assertSame(1, DaneaLink::query(Customer::class)->where('external_code', 'C002')->count());
        $this->assertSame('Nome Nuovo', DaneaLink::query(Customer::class)->where('external_code', 'C002')->sole()->entity->name);
    }

    public function test_it_recovers_instead_of_duplicating_when_another_sync_wins_the_race(): void
    {
        // L'altra sincronizzazione salva cliente e collegamento proprio tra la
        // ricerca (che non li trova) e l'inserimento: il vincolo di unicità
        // ferma il doppione e il secondo tentativo aggiorna quello esistente.
        $raceTriggered = false;
        Customer::saving(function (Customer $customer) use (&$raceTriggered): void {
            if ($raceTriggered || $customer->exists) {
                return;
            }
            $raceTriggered = true;
            $winner = fn () => DaneaLink::save(Customer::factory()->create(['name' => 'Creato Da Un Altro Processo']), 'C003');
            $winner();
            // L'annullamento del tentativo toglie anche la riga concorrente,
            // che nella realtà sta in un'altra connessione: la si rimette.
            Event::listen(TransactionRolledBack::class, function () use ($winner): void {
                if (DaneaLink::query(Customer::class)->where('external_code', 'C003')->doesntExist()) {
                    $winner();
                }
            });
        });

        $action = app(SyncDaneaCustomers::class);
        $result = $action->execute([$this->customerRow('C003', 'Nome Dalla Sincronizzazione')], [], str_repeat('a', 64));

        $this->assertTrue($raceTriggered, 'La corsa simulata non è scattata: il test non ha verificato nulla.');
        $this->assertSame(0, $result['created']);
        $this->assertSame(1, $result['updated']);
        $this->assertSame(1, DaneaLink::query(Customer::class)->where('external_code', 'C003')->count());
        $this->assertSame('Nome Dalla Sincronizzazione', DaneaLink::query(Customer::class)->where('external_code', 'C003')->sole()->entity->name);
    }

    public function test_the_database_rejects_a_true_duplicate_danea_code(): void
    {
        DaneaLink::save(Customer::factory()->create(), 'C004');

        $this->expectException(UniqueConstraintViolationException::class);

        DaneaLink::save(Customer::factory()->create(), 'C004');
    }

    /**
     * Correzione (16/09/2026, code review Danea, "un record malformato manda
     * in rollback l'intera sincronizzazione"): ogni cliente ha ora la
     * propria transazione - un solo record rotto non deve più bloccare
     * l'aggiornamento degli altri clienti nello stesso lotto.
     */
    public function test_a_malformed_row_does_not_block_the_rest_of_the_batch(): void
    {
        $action = app(SyncDaneaCustomers::class);

        $goodRow = $this->customerRow('C010');
        $badRow = $this->customerRow('C011');
        unset($badRow['profile']);

        $result = $action->execute([$goodRow, $badRow], [], str_repeat('a', 64));

        $this->assertSame(1, $result['created']);
        $this->assertSame(1, $result['failed']);
        $this->assertSame(1, DaneaLink::query(Customer::class)->where('external_code', 'C010')->count());
        $this->assertSame(0, DaneaLink::query(Customer::class)->where('external_code', 'C011')->count());
        $this->assertDatabaseCount('customers', 1);

        $run = DaneaSyncRun::query()->latest('id')->first();
        $this->assertSame(1, $run->failed_count);
        $this->assertSame('C011', $run->failed_rows[0]['danea_code']);
    }
}
