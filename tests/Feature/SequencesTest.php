<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\DocumentSequence;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\Sequences\SequenceGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class SequencesTest extends TestCase
{
    use RefreshDatabase;

    private const YEARLY = ['prefix' => 'C', 'pattern' => '{PREFIX}-{YYYY}-{SEQ}', 'padding' => 3, 'reset_policy' => 'yearly'];

    public function test_customers_receive_consecutive_codes_that_skip_the_ones_written_by_hand(): void
    {
        $this->actingAs($this->root());
        $this->get(route('clients.create'))->assertOk()->assertSee('CLI-00001');

        foreach ([null, 'CLI-00002', null, null] as $index => $code) {
            $this->post(route('clients.store'), ['name' => "Cliente {$index}", 'status' => 'active', 'code' => $code])->assertSessionHasNoErrors();
        }

        $this->assertSame(['CLI-00001', 'CLI-00002', 'CLI-00003', 'CLI-00004'], Customer::query()->orderBy('id')->pluck('code')->all());
    }

    public function test_a_customer_code_can_change_but_not_be_duplicated_or_emptied(): void
    {
        $this->actingAs($this->root());
        [$customer, $other] = Customer::factory()->count(2)->create()->all();
        $update = fn (?string $code) => $this->put(route('clients.update', $customer), ['name' => $customer->name, 'status' => 'active', 'code' => $code]);

        $update($other->code)->assertSessionHasErrors('code');
        $update('ROSSI 1')->assertSessionHasErrors('code');
        $update('ROSSI-1')->assertSessionHasNoErrors();
        $update(null)->assertSessionHasNoErrors();

        $this->assertSame('ROSSI-1', $customer->fresh()->code);
    }

    public function test_the_counter_restarts_with_the_new_year_of_the_local_timezone(): void
    {
        $this->travelTo('2026-06-01 10:00');
        $this->save(self::YEARLY);
        $this->assertSame(['C-2026-001', 'C-2026-002'], [$this->next(), $this->next()]);

        // In Italia è già il 2027, in UTC no.
        $this->travelTo('2026-12-31 23:30');
        $this->assertSame(['C-2027-001', 'C-2027-002'], [$this->next(), $this->next()]);
    }

    public function test_a_monthly_counter_restarts_every_month(): void
    {
        $this->travelTo('2026-06-30 10:00');
        $this->save(['prefix' => '', 'pattern' => '{YY}{MM}/{SEQ}', 'padding' => 2, 'reset_policy' => 'monthly']);
        $this->assertSame(['2606/01', '2606/02'], [$this->next(), $this->next()]);

        $this->travelTo('2026-07-01 10:00');
        $this->assertSame('2607/01', $this->next());
    }

    public function test_a_rolled_back_transaction_gives_the_number_back(): void
    {
        $this->assertThrows(fn () => DB::transaction(function (): void {
            $this->next();
            throw new RuntimeException('Errore dopo il numero');
        }), RuntimeException::class);

        $this->assertSame('CLI-00001', $this->next());
    }

    public function test_changing_the_format_keeps_the_codes_already_assigned(): void
    {
        $customer = Customer::factory()->create();

        $this->travelTo('2026-06-01 10:00');
        $this->save(self::YEARLY);

        $this->assertSame('CLI-00001', $customer->fresh()->code);
        $this->assertSame('C-2026-002', Customer::factory()->create()->code);
        $this->get(route('settings.sequences.index'))->assertOk()->assertSee('C-2026-003')->assertSee('Ultimo assegnato');
    }

    /** @param array<string, mixed> $changes */
    #[DataProvider('invalidSettings')]
    public function test_settings_that_would_produce_repeated_or_unusable_codes_are_rejected(array $changes, string $field): void
    {
        $this->actingAs($this->root())
            ->put(route('settings.sequences.update', 'customer'), [...self::YEARLY, ...$changes])
            ->assertSessionHasErrors($field, errorBag: 'sequence_customer');

        $this->assertSame('CLI', DocumentSequence::query()->where('entity_type', 'customer')->sole()->prefix);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function invalidSettings(): array
    {
        return [
            'senza progressivo' => [['pattern' => '{PREFIX}-{YYYY}'], 'pattern'],
            'annuale senza anno' => [['pattern' => '{PREFIX}-{SEQ}'], 'pattern'],
            'mensile senza mese' => [['reset_policy' => 'monthly'], 'pattern'],
            'segnaposto sconosciuto' => [['pattern' => '{PREFIX}-{YYYY}-{DD}-{SEQ}'], 'pattern'],
            'spazi' => [['pattern' => '{PREFIX} {YYYY} {SEQ}'], 'pattern'],
            'troppo lungo' => [['pattern' => '{PREFIX}-{YYYY}-{SEQ}-ABCDEFGHIJKLMNOPQRST'], 'pattern'],
            'cifre' => [['padding' => 9], 'padding'],
            'prefisso' => [['prefix' => '<b>'], 'prefix'],
            'numero' => [['next_number' => 0], 'next_number'],
        ];
    }

    public function test_only_who_has_the_permission_can_open_the_settings(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $this->actingAs($user)->get(route('settings.sequences.index'))->assertForbidden();
        $this->put(route('settings.sequences.update', 'customer'), self::YEARLY)->assertForbidden();

        $user->givePermissionTo('sequences.edit');
        $this->get(route('settings.sequences.index'))->assertOk();
        $this->put(route('settings.sequences.update', 'sconosciuta'), self::YEARLY)->assertNotFound();
    }

    public function test_a_work_order_gets_its_own_code_which_can_be_changed_but_not_duplicated(): void
    {
        $first = WorkOrder::factory()->create();
        $second = WorkOrder::factory()->create();
        $year = now()->setTimezone('Europe/Rome')->year;
        $this->assertSame(["WO-{$year}-0001", "WO-{$year}-0002"], [$first->code, $second->code]);

        $data = [...$second->only(['customer_site_id', 'title', 'priority']), 'priority' => 'medium', 'scheduled_start' => now()->toDateTimeString(), 'scheduled_end' => now()->addHour()->toDateTimeString()];
        $this->actingAs(User::factory()->create(['role' => 'root']));

        $this->patch(route('work-orders.update', $second), [...$data, 'code' => $first->code])->assertSessionHasErrors('code');
        $this->patch(route('work-orders.update', $second), [...$data, 'code' => 'INT-77'])->assertSessionHasNoErrors();
        $this->assertSame('INT-77', $second->fresh()->code);
    }

    private function next(): string
    {
        return $this->app->make(SequenceGenerator::class)->next('customer');
    }

    /** @param array<string, mixed> $settings */
    private function save(array $settings): void
    {
        $this->actingAs($this->root())->put(route('settings.sequences.update', 'customer'), $settings)->assertSessionHasNoErrors();
    }

    private function root(): User
    {
        return User::factory()->create(['role' => 'root']);
    }
}
