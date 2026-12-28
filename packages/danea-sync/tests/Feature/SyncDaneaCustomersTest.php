<?php

namespace Tests\Feature;

use Modules\DaneaSync\Actions\SyncDaneaCustomers;
use App\Models\Customer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        $this->assertDatabaseHas('customers', ['danea_code' => 'C001', 'name' => 'Cliente Test']);
    }

    public function test_it_updates_an_existing_customer_instead_of_duplicating_it(): void
    {
        $action = app(SyncDaneaCustomers::class);
        $action->execute([$this->customerRow('C002', 'Nome Vecchio')], [], str_repeat('a', 64));

        $result = $action->execute([$this->customerRow('C002', 'Nome Nuovo')], [], str_repeat('b', 64));

        $this->assertSame(0, $result['created']);
        $this->assertSame(1, $result['updated']);
        $this->assertSame(1, Customer::query()->where('danea_code', 'C002')->count());
        $this->assertDatabaseHas('customers', ['danea_code' => 'C002', 'name' => 'Nome Nuovo']);
    }

    public function test_it_recovers_instead_of_duplicating_when_another_sync_wins_the_race(): void
    {
        // Riproduce il bug trovato in code review il 14/09/2026, in modo
        // deterministico: l'evento "saving" scatta proprio nell'istante tra
        // il firstOrNew() (che non trova ancora il cliente) e l'INSERT vero
        // e proprio - iniettiamo lì la riga concorrente, così la nostra
        // save() incontra DAVVERO il vincolo unique appena aggiunto, non
        // solo in teoria. upsertCustomer() deve ritentare una volta, trovare
        // il cliente appena creato dall'altro processo e aggiornarlo -
        // niente eccezione propagata, niente riga duplicata.
        $raceTriggered = false;
        Customer::saving(function (Customer $customer) use (&$raceTriggered): void {
            if ($raceTriggered || $customer->danea_code !== 'C003' || $customer->exists) {
                return;
            }
            $raceTriggered = true;

            Customer::withoutEvents(
                fn () => Customer::factory()->create(['danea_code' => 'C003', 'name' => 'Creato Da Un Altro Processo'])
            );
        });

        $action = app(SyncDaneaCustomers::class);
        $result = $action->execute([$this->customerRow('C003', 'Nome Dalla Sincronizzazione')], [], str_repeat('a', 64));

        $this->assertTrue($raceTriggered, 'La corsa simulata non è scattata: il test non ha verificato nulla.');
        $this->assertSame(0, $result['created']);
        $this->assertSame(1, $result['updated']);
        $this->assertSame(1, Customer::query()->where('danea_code', 'C003')->count());
        $this->assertDatabaseHas('customers', ['danea_code' => 'C003', 'name' => 'Nome Dalla Sincronizzazione']);
    }

    public function test_the_database_rejects_a_true_duplicate_danea_code(): void
    {
        // Prova diretta del vincolo unique aggiunto alla migration: non
        // passa dall'azione, verifica solo che il database stesso non
        // permetta più due righe con lo stesso danea_code.
        Customer::factory()->create(['danea_code' => 'C004']);

        $this->expectException(UniqueConstraintViolationException::class);

        Customer::factory()->create(['danea_code' => 'C004']);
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
        $this->assertDatabaseHas('customers', ['danea_code' => 'C010']);
        $this->assertDatabaseMissing('customers', ['danea_code' => 'C011']);

        $run = \Modules\DaneaSync\Models\DaneaSyncRun::query()->latest('id')->first();
        $this->assertSame(1, $run->failed_count);
        $this->assertSame('C011', $run->failed_rows[0]['danea_code']);
    }
}
