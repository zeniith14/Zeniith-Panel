<?php

namespace Tests\Feature\Api;

use App\Models\Customer;
use App\Models\CustomerSite;
use App\Support\CustomerFolder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\DaneaSync\Actions\SyncDaneaCustomers;
use Modules\DaneaSync\Models\DaneaCustomerContact;
use Modules\DaneaSync\Models\DaneaCustomerProfile;
use Modules\DaneaSync\Models\DaneaSyncCommand;
use Modules\DaneaSync\Support\DaneaLink;
use Tests\TestCase;

class DaneaSyncControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['danea-sync.sync_token' => 'test-danea-token']);
    }

    public function test_sync_requires_the_configured_bearer_token(): void
    {
        $this->postJson(route('api.danea.sync'), $this->payload([$this->customerRow()]))
            ->assertUnauthorized();
    }

    public function test_daemon_atomically_claims_a_pending_manual_sync_command(): void
    {
        $command = DaneaSyncCommand::factory()->create(['requested_by' => null]);

        $this->getJson(route('api.danea.sync-command'))
            ->assertUnauthorized();

        $this->withHeaders($this->authHeaders())
            ->getJson(route('api.danea.sync-command'))
            ->assertOk()
            ->assertJson([
                'status' => 'ok',
                'force_sync' => true,
                'sync_command_id' => $command->id,
            ]);

        $this->assertSame('processing', $command->fresh()->status);
        $this->withHeaders($this->authHeaders())
            ->getJson(route('api.danea.sync-command'))
            ->assertJson(['force_sync' => false]);
    }

    public function test_successful_sync_completes_the_manual_command(): void
    {
        $command = DaneaSyncCommand::factory()->create(['requested_by' => null]);

        $this->withHeaders($this->authHeaders())->getJson(route('api.danea.sync-command'))->assertOk();

        $this->withHeaders($this->authHeaders())
            ->postJson(route('api.danea.sync'), [
                ...$this->payload([$this->customerRow()]),
                'sync_command_id' => $command->id,
            ])
            ->assertOk();

        $command->refresh();
        $this->assertSame('completed', $command->status);
        $this->assertNotNull($command->completed_at);
        $this->assertNotNull($command->danea_sync_run_id);
    }

    /**
     * Correzione (16/09/2026, code review Danea, "nessuna gestione
     * eccezioni"): un errore imprevisto (qui simulato) non deve mai
     * risalire come pagina di errore HTML - lo script Python che chiama
     * questo endpoint sa leggere solo JSON.
     */
    public function test_an_unexpected_failure_returns_a_clean_json_error_instead_of_a_crash(): void
    {
        $this->mock(SyncDaneaCustomers::class, function ($mock): void {
            $mock->shouldReceive('execute')->andThrow(new \RuntimeException('Connessione al database persa'));
        });

        $this->withHeaders($this->authHeaders())
            ->postJson(route('api.danea.sync'), $this->payload([$this->customerRow()]))
            ->assertStatus(500)
            ->assertJson(['status' => 'error']);
    }

    public function test_a_failed_claimed_command_is_returned_to_the_pending_queue(): void
    {
        $command = DaneaSyncCommand::factory()->create(['requested_by' => null]);
        $this->mock(SyncDaneaCustomers::class, function ($mock): void {
            $mock->shouldReceive('execute')->andThrow(new \RuntimeException('Connessione al database persa'));
        });

        $this->withHeaders($this->authHeaders())->getJson(route('api.danea.sync-command'))->assertOk();
        $this->withHeaders($this->authHeaders())
            ->postJson(route('api.danea.sync'), [
                ...$this->payload([$this->customerRow()]),
                'sync_command_id' => $command->id,
            ])
            ->assertStatus(500);

        $this->assertSame('pending', $command->fresh()->status);
    }

    public function test_zeniith_customer_is_imported_with_complete_profile_and_connectivity(): void
    {
        $response = $this->withHeaders($this->authHeaders())
            ->postJson(route('api.danea.sync'), $this->payload([
                $this->customerRow([
                    'address' => 'Via Roma 10',
                    'city' => 'Palermo',
                    'email' => 'cliente@example.test',
                    'notes' => 'Nota completa da Danea',
                    'extra1' => ' ZENIITH ',
                ]),
            ]));

        $response->assertOk()->assertJson([
            'status' => 'ok',
            'created' => 1,
            'updated' => 0,
            'excluded' => 0,
            'archived' => 0,
            'total' => 1,
        ]);

        $link = DaneaLink::query(Customer::class)->where('external_code', '00042')->sole();
        $this->assertSame([42, true], [$link->data['internal_id'], $link->data['connectivity']]);
        $this->assertSame(['Cliente Danea Srl', 'active'], [$link->entity->name, $link->entity->status]);
        $this->assertDatabaseHas('danea_customer_profiles', [
            'danea_code' => '00042',
            'danea_internal_id' => 42,
            'address' => 'Via Roma 10',
            'city' => 'Palermo',
            'notes' => 'Nota completa da Danea',
            'extra1' => 'ZENIITH',
        ]);
        $this->assertDatabaseHas('danea_sync_runs', [
            'status' => 'completed',
            'received_count' => 1,
            'created_count' => 1,
        ]);
    }

    public function test_empty_extra1_is_imported_without_connectivity(): void
    {
        $this->withHeaders($this->authHeaders())
            ->postJson(route('api.danea.sync'), $this->payload([
                $this->customerRow(['extra1' => null]),
            ]))
            ->assertOk();

        $link = DaneaLink::query(Customer::class)->where('external_code', '00042')->sole();
        $this->assertSame([42, false], [$link->data['internal_id'], $link->data['connectivity']]);
        $this->assertSame(['Cliente Danea Srl', 'active'], [$link->entity->name, $link->entity->status]);
    }

    public function test_sync_imports_legal_and_operational_sites_with_every_danea_destination_field(): void
    {
        $sites = [
            $this->siteRow(),
            $this->siteRow([
                'danea_site_key' => 'destination:91',
                'danea_destination_id' => '91',
                'type' => 'operational',
                'name' => 'Magazzino Palermo',
                'address' => 'Via Porto 4',
                'data' => [
                    'IDAnagrDest' => 91,
                    'IDAnagr' => 42,
                    'Nome' => 'Magazzino Palermo',
                    'CampoPersonalizzato' => 'Valore da conservare',
                ],
            ]),
        ];

        $this->withHeaders($this->authHeaders())
            ->postJson(route('api.danea.sync'), $this->payload([
                $this->customerRow([], ['sites' => $sites]),
            ]))
            ->assertOk();

        $this->assertDatabaseCount('customer_sites', 2);
        $legalSite = DaneaLink::query(CustomerSite::class)->where('external_code', 'like', '%:legal')->sole()->entity;
        $operationalLink = DaneaLink::query(CustomerSite::class)->where('external_code', 'like', '%:destination:91')->sole();
        $operationalSite = $operationalLink->entity;
        $this->assertSame('legal', $legalSite->site_type);
        $this->assertSame('operational', $operationalSite->site_type);
        $this->assertSame($legalSite->id, $operationalSite->parent_id);
        $this->assertSame('Valore da conservare', $operationalLink->data['fields']['CampoPersonalizzato']);
    }

    public function test_sync_updates_sites_without_duplicates_and_releases_removed_destinations(): void
    {
        $initialSites = [
            $this->siteRow(),
            $this->siteRow([
                'danea_site_key' => 'destination:91',
                'danea_destination_id' => '91',
                'type' => 'operational',
                'name' => 'Magazzino Palermo',
            ]),
        ];
        $this->withHeaders($this->authHeaders())
            ->postJson(route('api.danea.sync'), $this->payload([
                $this->customerRow([], ['sites' => $initialSites]),
            ]))
            ->assertOk();

        $updatedLegalSite = $this->siteRow(['address' => 'Via Nuova 20']);
        $this->withHeaders($this->authHeaders())
            ->postJson(route('api.danea.sync'), $this->payload([
                $this->customerRow([], ['sites' => [$updatedLegalSite]]),
            ]))
            ->assertOk();

        $this->assertDatabaseCount('customer_sites', 2);
        $legalSite = DaneaLink::query(CustomerSite::class)->where('external_code', 'like', '%:legal')->sole()->entity;
        $this->assertSame(['Via Nuova 20', 'active'], [$legalSite->address, $legalSite->status]);
        $removedDestination = DaneaLink::query(CustomerSite::class)->where('external_code', 'like', '%:destination:91')->sole();
        $this->assertSame('released', $removedDestination->entity->status);
        $this->assertNotNull($removedDestination->removed_at);
    }

    public function test_sync_imports_contacts_with_every_tcontatti_field(): void
    {
        $contact = $this->contactRow();

        $this->withHeaders($this->authHeaders())
            ->postJson(route('api.danea.sync'), $this->payload([
                $this->customerRow([], ['contacts' => [$contact]]),
            ]))
            ->assertOk();

        $this->assertDatabaseCount('danea_customer_contacts', 1);
        $importedContact = DaneaCustomerContact::query()->firstOrFail();
        $this->assertSame('Mario Rossi', $importedContact->name);
        $this->assertTrue($importedContact->is_admin_reference);
        $this->assertSame('Valore completo', $importedContact->danea_data['CampoPersonalizzato']);
        // MySQL riordina le chiavi delle colonne JSON: contano i campi, non l'ordine.
        $this->assertEqualsCanonicalizing(array_keys($contact['data']), array_keys($importedContact->danea_data));
    }

    public function test_old_daemon_payload_does_not_change_existing_danea_sites(): void
    {
        $customer = Customer::factory()->create();
        DaneaLink::save($customer, '00042');
        $site = CustomerSite::factory()->for($customer)->create([
            'site_type' => 'legal',
            'status' => 'active',
        ]);
        $siteLink = DaneaLink::save($site, DaneaLink::siteId($customer, 'legal'));

        $this->withHeaders($this->authHeaders())
            ->postJson(route('api.danea.sync'), $this->payload([$this->customerRow()]))
            ->assertOk();

        $this->assertSame('active', $site->refresh()->status);
        $this->assertNull($siteLink->refresh()->removed_at);
    }

    public function test_existing_customer_is_updated_without_duplication_or_overwriting_manual_suspension(): void
    {
        $existing = Customer::factory()->create(['name' => 'Vecchio nome', 'status' => 'suspended']);
        DaneaLink::save($existing, '00042');

        $this->withHeaders($this->authHeaders())
            ->postJson(route('api.danea.sync'), $this->payload([
                $this->customerRow(['name' => 'Nuovo nome Danea']),
            ]))
            ->assertOk()
            ->assertJson(['created' => 0, 'updated' => 1]);

        $this->assertDatabaseCount('customers', 1);
        $customer = $existing->refresh();
        $this->assertSame('Nuovo nome Danea', $customer->name);
        $this->assertSame('suspended', $customer->status);
    }

    public function test_customer_with_no_in_extra1_is_rejected_from_import_rows(): void
    {
        $this->withHeaders($this->authHeaders())
            ->postJson(route('api.danea.sync'), $this->payload([
                $this->customerRow(['extra1' => ' no ']),
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['customers.0.profile.extra1']);

        $this->assertDatabaseCount('customers', 0);
        $this->assertDatabaseCount('danea_sync_runs', 0);
    }

    public function test_excluded_code_archives_an_existing_customer_and_removes_its_danea_profile(): void
    {
        $customer = Customer::factory()->create(['status' => 'active']);
        $link = DaneaLink::save($customer, '00042', ['data' => ['connectivity' => true]]);
        DaneaCustomerProfile::factory()->for($customer)->create([
            'danea_code' => '00042',
            'danea_internal_id' => 42,
        ]);

        $this->withHeaders($this->authHeaders())
            ->postJson(route('api.danea.sync'), $this->payload([], ['00042', 'UNKNOWN']))
            ->assertOk()
            ->assertJson([
                'created' => 0,
                'updated' => 0,
                'excluded' => 2,
                'archived' => 1,
                'total' => 0,
            ]);

        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'status' => 'archived',
        ]);
        $link->refresh();
        $this->assertFalse($link->data['connectivity']);
        $this->assertNotNull($link->removed_at);
        $this->assertDatabaseMissing('danea_customer_profiles', ['customer_id' => $customer->id]);
        $this->assertDatabaseMissing('external_identifiers', ['external_code' => 'UNKNOWN']);
    }

    public function test_archiving_a_customer_deletes_its_empty_folder(): void
    {
        Storage::fake('local');
        $customer = Customer::factory()->create();
        DaneaLink::save($customer, '00042');
        app(CustomerFolder::class)->ensure($customer);
        Storage::disk('local')->assertExists("customers/{$customer->id}");

        $this->withHeaders($this->authHeaders())
            ->postJson(route('api.danea.sync'), $this->payload([], ['00042']))
            ->assertOk();

        Storage::disk('local')->assertMissing("customers/{$customer->id}");
    }

    public function test_archiving_a_customer_keeps_its_folder_when_it_has_documents(): void
    {
        Storage::fake('local');
        $customer = Customer::factory()->create();
        DaneaLink::save($customer, '00042');
        app(CustomerFolder::class)->ensure($customer);
        Storage::disk('local')->put("customers/{$customer->id}/contratto.pdf", 'contenuto');

        $this->withHeaders($this->authHeaders())
            ->postJson(route('api.danea.sync'), $this->payload([], ['00042']))
            ->assertOk();

        Storage::disk('local')->assertExists("customers/{$customer->id}/contratto.pdf");
    }

    public function test_duplicate_danea_codes_are_rejected_without_partial_writes(): void
    {
        $this->withHeaders($this->authHeaders())
            ->postJson(route('api.danea.sync'), $this->payload([
                $this->customerRow(),
                $this->customerRow(['name' => 'Duplicato'], ['danea_internal_id' => 43]),
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['customers.1.danea_code']);

        $this->assertDatabaseCount('customers', 0);
    }

    public function test_unknown_profile_fields_are_rejected(): void
    {
        $this->withHeaders($this->authHeaders())
            ->postJson(route('api.danea.sync'), $this->payload([
                $this->customerRow(['campo_inventato' => 'valore']),
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['customers.0.profile']);

        $this->assertDatabaseCount('customers', 0);
    }

    /** @return array{Authorization: string} */
    private function authHeaders(): array
    {
        return ['Authorization' => 'Bearer test-danea-token'];
    }

    /**
     * @param  array<int, array<string, mixed>>  $customers
     * @param  array<int, string>  $excludedCodes
     * @return array<string, mixed>
     */
    private function payload(array $customers, array $excludedCodes = []): array
    {
        return [
            'source_checksum' => str_repeat('a', 64),
            'customers' => $customers,
            'excluded_danea_codes' => $excludedCodes,
        ];
    }

    /**
     * @param  array<string, mixed>  $profileOverrides
     * @param  array<string, mixed>  $rowOverrides
     * @return array<string, mixed>
     */
    private function customerRow(array $profileOverrides = [], array $rowOverrides = []): array
    {
        return array_replace([
            'danea_code' => '00042',
            'danea_internal_id' => 42,
            'profile' => array_replace([
                'name' => 'Cliente Danea Srl',
                'is_customer' => true,
                'is_supplier' => false,
                'default_withholding_tax' => false,
                'send_documents_by_email' => false,
                'temporary_deleted' => false,
                'extra1' => 'ZENIITH',
            ], $profileOverrides),
        ], $rowOverrides);
    }

    /** @param  array<string, mixed>  $overrides */
    private function siteRow(array $overrides = []): array
    {
        return array_replace([
            'danea_site_key' => 'legal',
            'danea_destination_id' => null,
            'type' => 'legal',
            'name' => 'Sede legale',
            'address' => 'Via Roma 10',
            'postal_code' => '90100',
            'city' => 'Palermo',
            'province' => 'PA',
            'country' => 'Italia',
            'data' => [
                'IDAnagr' => 42,
                'Indirizzo' => 'Via Roma 10',
            ],
        ], $overrides);
    }

    /** @param  array<string, mixed>  $overrides */
    private function contactRow(array $overrides = []): array
    {
        return array_replace([
            'danea_contact_key' => str_repeat('c', 64),
            'name' => 'Mario Rossi',
            'is_admin_reference' => true,
            'phone' => '091123456',
            'mobile' => '3331234567',
            'fax' => null,
            'email' => 'mario@example.test',
            'pec' => 'mario@pec.example.test',
            'notes' => 'Referente amministrativo',
            'data' => [
                'IDAnagr' => 42,
                'Contatto' => 'Mario Rossi',
                'RifAmmin' => 1,
                'Tel' => '091123456',
                'Cell' => '3331234567',
                'Fax' => null,
                'Email' => 'mario@example.test',
                'Pec' => 'mario@pec.example.test',
                'Note' => 'Referente amministrativo',
                'CampoPersonalizzato' => 'Valore completo',
            ],
        ], $overrides);
    }
}
