<?php

namespace Tests\Feature;

use Modules\DaneaSync\Actions\SyncDaneaCustomers;
use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\SiteAssignment;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ManualCustomerSitesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    private function editor(string ...$extra): User
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->givePermissionTo('clients.view', 'clients.edit', ...$extra);

        return $user;
    }

    /** @return array<string, mixed> */
    private function daneaRow(string $code, array $sites): array
    {
        return [
            'danea_code' => $code,
            'danea_internal_id' => 42,
            'profile' => ['name' => 'Cliente Danea', 'email' => 'c@example.test', 'is_customer' => true, 'is_supplier' => false,
                'default_withholding_tax' => false, 'send_documents_by_email' => false, 'temporary_deleted' => false],
            'sites' => $sites,
        ];
    }

    /** @return array<string, mixed> */
    private function daneaSite(string $key, string $type, string $name): array
    {
        return ['danea_site_key' => $key, 'danea_destination_id' => $key === 'legal' ? null : substr($key, 12), 'type' => $type, 'name' => $name,
            'address' => 'Via Danea 1', 'postal_code' => '80100', 'city' => 'Napoli', 'province' => 'NA', 'country' => 'Italia', 'data' => ['k' => $key]];
    }

    private function sync(array $sites, string $checksum): void
    {
        app(SyncDaneaCustomers::class)->execute([$this->daneaRow('C900', $sites)], [], str_repeat($checksum, 64));
    }

    public function test_a_site_can_be_added_by_hand_and_is_flagged_manual(): void
    {
        $customer = Customer::factory()->create();
        $legal = CustomerSite::factory()->for($customer)->create(['site_type' => 'legal', 'danea_site_key' => 'legal']);

        $this->actingAs($this->editor())->post(route('clients.sites.store', $customer), [
            'name' => 'Magazzino Bari', 'address' => 'Via Roma 5', 'city' => 'Bari', 'province' => 'BA', 'postal_code' => '70100',
        ])->assertRedirect(route('clients.show', $customer));

        $site = $customer->sites()->where('name', 'Magazzino Bari')->firstOrFail();
        $this->assertTrue($site->isManual());
        $this->assertSame('operational', $site->site_type);
        $this->assertSame($legal->id, $site->parent_id);
    }

    public function test_multiple_manual_sites_do_not_collide_with_each_other(): void
    {
        $customer = Customer::factory()->create();
        $user = $this->editor();

        foreach (['Sede A', 'Sede B', 'Sede C'] as $name) {
            $this->actingAs($user)->post(route('clients.sites.store', $customer), ['name' => $name])->assertRedirect();
        }

        $this->assertSame(3, $customer->sites()->whereNull('danea_site_key')->count());
    }

    public function test_danea_sync_never_removes_or_alters_manual_sites_and_keeps_them_when_the_customer_is_resynced(): void
    {
        $this->sync([$this->daneaSite('legal', 'legal', 'Sede legale')], 'a');
        $customer = Customer::query()->where('danea_code', 'C900')->firstOrFail();
        $manual = CustomerSite::factory()->for($customer)->create(['name' => 'Sede manuale', 'address' => 'Via Mia 9', 'danea_site_key' => null, 'status' => 'active']);

        // Danea reinvia solo la sede legale, poi ne aggiunge altre due: la sede manuale resta identica.
        $this->sync([$this->daneaSite('legal', 'legal', 'Sede legale')], 'b');
        $this->sync([
            $this->daneaSite('legal', 'legal', 'Sede legale'),
            $this->daneaSite('destination:1', 'operational', 'Deposito 1'),
            $this->daneaSite('destination:2', 'operational', 'Deposito 2'),
        ], 'c');

        $manual->refresh();
        $this->assertSame('Sede manuale', $manual->name);
        $this->assertSame('Via Mia 9', $manual->address);
        $this->assertSame('active', $manual->status);
        $this->assertNull($manual->danea_excluded_at);
        $this->assertSame(4, $customer->sites()->count());
        $this->assertSame(3, $customer->sites()->whereNotNull('danea_site_key')->count());
    }

    public function test_when_danea_drops_its_sites_only_danea_sites_are_released(): void
    {
        $this->sync([$this->daneaSite('legal', 'legal', 'Sede legale'), $this->daneaSite('destination:1', 'operational', 'Deposito 1')], 'a');
        $customer = Customer::query()->where('danea_code', 'C900')->firstOrFail();
        $manual = CustomerSite::factory()->for($customer)->create(['danea_site_key' => null, 'status' => 'active']);

        $this->sync([$this->daneaSite('legal', 'legal', 'Sede legale')], 'b');

        $this->assertSame('released', $customer->sites()->where('danea_site_key', 'destination:1')->value('status'));
        $this->assertSame('active', $manual->fresh()->status);
        $this->assertNull($manual->fresh()->danea_excluded_at);
    }

    public function test_danea_imported_sites_cannot_be_edited_or_deleted_by_hand(): void
    {
        $customer = Customer::factory()->create();
        $danea = CustomerSite::factory()->for($customer)->create(['danea_site_key' => 'destination:7', 'name' => 'Deposito 7']);
        $user = $this->editor();

        $this->actingAs($user)->put(route('clients.sites.update', [$customer, $danea]), ['name' => 'Rinominata'])->assertSessionHasErrors('site');
        $this->actingAs($user)->delete(route('clients.sites.destroy', [$customer, $danea]))->assertSessionHasErrors('site');

        $this->assertSame('Deposito 7', $danea->fresh()->name);
    }

    public function test_manual_sites_can_be_edited_and_deleted_unless_in_use(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create(['danea_site_key' => null, 'name' => 'Vecchio nome']);
        $used = CustomerSite::factory()->for($customer)->create(['danea_site_key' => null]);
        SiteAssignment::factory()->create(['customer_site_id' => $used->id]);
        $user = $this->editor();

        $this->actingAs($user)->put(route('clients.sites.update', [$customer, $site]), ['name' => 'Nuovo nome'])->assertRedirect();
        $this->assertSame('Nuovo nome', $site->fresh()->name);

        $this->actingAs($user)->delete(route('clients.sites.destroy', [$customer, $used]))->assertSessionHasErrors('site');
        $this->assertDatabaseHas('customer_sites', ['id' => $used->id]);

        $this->actingAs($user)->delete(route('clients.sites.destroy', [$customer, $site]))->assertRedirect();
        $this->assertDatabaseMissing('customer_sites', ['id' => $site->id]);
    }

    public function test_site_routes_require_clients_edit_and_respect_customer_scope(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create(['danea_site_key' => null]);
        $otherCustomer = Customer::factory()->create();
        $viewer = User::factory()->create(['role' => 'user']);
        $viewer->givePermissionTo('clients.view');

        $this->actingAs($viewer)->post(route('clients.sites.store', $customer), ['name' => 'X'])->assertForbidden();
        $this->actingAs($viewer)->delete(route('clients.sites.destroy', [$customer, $site]))->assertForbidden();
        $this->actingAs($this->editor())->delete(route('clients.sites.destroy', [$otherCustomer, $site]))->assertNotFound();
        $this->assertDatabaseHas('customer_sites', ['id' => $site->id]);
    }

    public function test_the_client_page_offers_the_add_site_form_only_to_editors(): void
    {
        $customer = Customer::factory()->create();
        $viewer = User::factory()->create(['role' => 'user']);
        $viewer->givePermissionTo('clients.view');

        $this->actingAs($viewer)->get(route('clients.show', $customer))->assertOk()->assertDontSee('Aggiungi sede');
        $this->actingAs($this->editor())->get(route('clients.show', $customer))->assertOk()->assertSee('Aggiungi sede');
    }

    public function test_the_client_list_has_icon_actions_open_work_orders_and_sorting(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->givePermissionTo('clients.view', 'clients.edit', 'services.view', 'map.view', 'assets.view');
        $busy = Customer::factory()->create(['name' => 'Zeta Busy', 'danea_code' => '0100']);
        $idle = Customer::factory()->create(['name' => 'Alfa Idle', 'danea_code' => '0900']);
        $site = CustomerSite::factory()->for($busy)->create();
        WorkOrder::factory()->count(2)->create(['customer_site_id' => $site->id, 'status' => 'in_progress']);
        WorkOrder::factory()->create(['customer_site_id' => $site->id, 'status' => 'completed']);

        $this->actingAs($user)->get(route('clients.index'))->assertOk()
            ->assertSee('Scheda cliente')->assertSee('Mostra sulla mappa')->assertSee('Modifica cliente')
            ->assertDontSee('aria-label="Asset"', false)->assertDontSee('aria-label="Sedi"', false)
            ->assertViewHas('customers', fn ($customers) => $customers->firstWhere('id', $busy->id)->open_work_orders_count === 2
                && $customers->firstWhere('id', $idle->id)->open_work_orders_count === 0);

        $this->actingAs($user)->get(route('clients.index', ['sort' => 'wo', 'dir' => 'desc']))
            ->assertViewHas('customers', fn ($customers) => $customers->first()->id === $busy->id);
        $this->actingAs($user)->get(route('clients.index', ['sort' => 'danea_code', 'dir' => 'desc']))
            ->assertViewHas('customers', fn ($customers) => $customers->first()->id === $idle->id);
        $this->actingAs($user)->get(route('clients.index', ['sort' => 'password']))->assertSessionHasErrors('sort');
    }
}
