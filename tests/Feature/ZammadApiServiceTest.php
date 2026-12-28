<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerSite;
use App\Services\ZammadApiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class ZammadApiServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): ZammadApiService
    {
        return app(ZammadApiService::class);
    }

    /**
     * Bug reale, segnalato con un confronto diretto con Zammad: l'endpoint
     * semplice "GET /tickets" tornava solo un lotto arbitrario di ticket
     * vecchi (email di backup automatiche di mesi prima), mai i ticket
     * davvero recenti - la documentazione Zammad lo sconsiglia per un
     * elenco vero. L'endpoint di ricerca ordina davvero lato server.
     */
    public function test_lists_tickets_via_the_search_endpoint_sorted_by_most_recently_updated(): void
    {
        config(['services.zammad.url' => 'https://zeniith.zammad.example', 'services.zammad.token' => 'secret-token']);
        Http::fake(['https://zeniith.zammad.example/api/v1/tickets/search*' => Http::response([['id' => 1]])]);

        $this->service()->tickets();

        Http::assertSent(fn ($request) => $request->url() === 'https://zeniith.zammad.example/api/v1/tickets/search?query=%2A&sort_by=updated_at&order_by=desc&limit=100&offset=0');
    }

    public function test_does_nothing_when_zammad_is_not_configured(): void
    {
        config(['services.zammad.url' => null, 'services.zammad.token' => null]);
        $customer = Customer::factory()->create();

        $this->service()->syncOrganization($customer);

        Http::assertNothingSent();
        $this->assertNull($customer->fresh()->zammad_organization_id);
    }

    public function test_creates_a_new_organization_and_stores_its_id(): void
    {
        config(['services.zammad.url' => 'https://zeniith.zammad.example', 'services.zammad.token' => 'secret-token']);
        $customer = Customer::factory()->create([
            'name' => 'De Prova S.r.l.',
            'vat_number' => 'IT12345678901',
            'email' => 'info@deprova.example',
            'phone' => '081 1234567',
            'danea_code' => 'DV001',
        ]);

        Http::fake([
            'https://zeniith.zammad.example/api/v1/organizations?*' => Http::response([]),
            'https://zeniith.zammad.example/api/v1/organizations' => Http::response(['id' => 42, 'name' => 'De Prova S.r.l.'], 201),
        ]);

        $this->service()->syncOrganization($customer);

        Http::assertSent(function ($request) {
            if ($request->method() !== 'POST' || ! str_ends_with($request->url(), '/organizations')) {
                return false;
            }

            return $request->hasHeader('Authorization', 'Token token=secret-token')
                && $request['name'] === 'De Prova S.r.l.'
                && str_contains($request['note'], 'IT12345678901')
                && str_contains($request['note'], 'info@deprova.example')
                && str_contains($request['note'], '081 1234567')
                && $request['zn_danea_code'] === 'DV001';
        });

        $customer->refresh();
        $this->assertSame(42, $customer->zammad_organization_id);
        $this->assertNotNull($customer->zammad_synced_at);
    }

    public function test_sends_the_legal_and_operational_site_addresses(): void
    {
        config(['services.zammad.url' => 'https://zeniith.zammad.example', 'services.zammad.token' => 'secret-token']);
        $customer = Customer::factory()->create();
        $legal = CustomerSite::factory()->for($customer)->create([
            'site_type' => 'legal', 'address' => 'Via Roma 1', 'postal_code' => '80100', 'city' => 'Napoli', 'province' => 'NA', 'country' => 'Italia',
        ]);
        $operational = CustomerSite::factory()->for($customer)->create([
            'site_type' => 'operational', 'address' => 'Via Milano 2', 'postal_code' => '20100', 'city' => 'Milano', 'province' => 'MI', 'country' => 'Italia',
        ]);

        Http::fake([
            'https://zeniith.zammad.example/api/v1/organizations?*' => Http::response([]),
            'https://zeniith.zammad.example/api/v1/organizations' => Http::response(['id' => 1], 201),
        ]);

        $this->service()->syncOrganization($customer);

        Http::assertSent(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '/organizations') && $request['zn_sede_legale'] === $legal->fullAddress()
            && $request['zn_sede_operativa'] === $operational->fullAddress());
    }

    /**
     * Un cliente senza sede operativa configurata deve comunque mandare un
     * indirizzo vero a Zammad, non un campo vuoto - Customer::
     * operationalSite() ripiega da sola sulla sede legale.
     */
    public function test_falls_back_to_the_legal_address_when_there_is_no_operational_site(): void
    {
        config(['services.zammad.url' => 'https://zeniith.zammad.example', 'services.zammad.token' => 'secret-token']);
        $customer = Customer::factory()->create();
        $legal = CustomerSite::factory()->for($customer)->create(['site_type' => 'legal']);

        Http::fake([
            'https://zeniith.zammad.example/api/v1/organizations?*' => Http::response([]),
            'https://zeniith.zammad.example/api/v1/organizations' => Http::response(['id' => 1], 201),
        ]);

        $this->service()->syncOrganization($customer);

        Http::assertSent(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '/organizations') && $request['zn_sede_legale'] === $legal->fullAddress()
            && $request['zn_sede_operativa'] === $legal->fullAddress());
    }

    public function test_updates_the_existing_organization_instead_of_creating_a_new_one(): void
    {
        config(['services.zammad.url' => 'https://zeniith.zammad.example', 'services.zammad.token' => 'secret-token']);
        // zammad_organization_id non è in $fillable (scritto solo da
        // ZammadApiService via forceFill): va impostato così anche nel test.
        $customer = Customer::factory()->create();
        $customer->forceFill(['zammad_organization_id' => 42])->saveQuietly();

        Http::fake([
            'https://zeniith.zammad.example/api/v1/organizations/42' => Http::response(['id' => 42], 200),
        ]);

        $this->service()->syncOrganization($customer);

        Http::assertSent(fn ($request) => $request->url() === 'https://zeniith.zammad.example/api/v1/organizations/42' && $request->method() === 'PUT');
    }

    public function test_links_an_existing_organization_instead_of_creating_a_duplicate(): void
    {
        config(['services.zammad.url' => 'https://zeniith.zammad.example', 'services.zammad.token' => 'secret-token']);
        $customer = Customer::factory()->create(['name' => 'Alfanet SRL']);

        Http::fake([
            'https://zeniith.zammad.example/api/v1/organizations?*' => Http::response([
                ['id' => 7, 'name' => 'Alfanet s.r.l'],
                ['id' => 8, 'name' => 'Altra Azienda'],
            ]),
        ]);

        $this->service()->syncOrganization($customer);

        Http::assertNotSent(fn ($request) => in_array($request->method(), ['POST', 'PUT'], true));
        $this->assertSame(7, $customer->fresh()->zammad_organization_id);
    }

    public function test_creates_nothing_when_more_organizations_match_the_customer(): void
    {
        config(['services.zammad.url' => 'https://zeniith.zammad.example', 'services.zammad.token' => 'secret-token']);
        $customer = Customer::factory()->create(['name' => 'ABC']);

        Http::fake([
            'https://zeniith.zammad.example/api/v1/organizations?*' => Http::response([
                ['id' => 1, 'name' => 'A.B.C.'],
                ['id' => 2, 'name' => 'ABC'],
            ]),
        ]);

        $this->service()->syncOrganization($customer);

        Http::assertNotSent(fn ($request) => in_array($request->method(), ['POST', 'PUT'], true));
        $this->assertNull($customer->fresh()->zammad_organization_id);
    }

    public function test_creates_nothing_when_the_organization_list_cannot_be_read(): void
    {
        config(['services.zammad.url' => 'https://zeniith.zammad.example', 'services.zammad.token' => 'secret-token']);
        $customer = Customer::factory()->create();

        Http::fake(['https://zeniith.zammad.example/api/v1/organizations?*' => Http::response([], 500)]);

        $this->service()->syncOrganization($customer);

        Http::assertNotSent(fn ($request) => $request->method() === 'POST');
        $this->assertNull($customer->fresh()->zammad_organization_id);
    }

    public function test_creates_a_contact_user_together_with_a_new_organization(): void
    {
        config(['services.zammad.url' => 'https://zeniith.zammad.example', 'services.zammad.token' => 'secret-token']);
        $customer = Customer::factory()->create(['name' => 'Nuova Azienda', 'email' => 'info@nuova.example']);

        Http::fake([
            'https://zeniith.zammad.example/api/v1/organizations?*' => Http::response([]),
            'https://zeniith.zammad.example/api/v1/organizations' => Http::response(['id' => 60, 'name' => 'Nuova Azienda'], 201),
            'https://zeniith.zammad.example/api/v1/users' => Http::response(['id' => 900], 201),
        ]);

        $this->service()->syncOrganization($customer);

        Http::assertSent(fn ($request) => $request->url() === 'https://zeniith.zammad.example/api/v1/users'
            && $request['organization_id'] === 60
            && $request['email'] === 'info@nuova.example'
            && $request['firstname'] === 'Segreteria'
            && $request['lastname'] === 'Nuova Azienda'
            && $request['roles'] === ['Customer']);
    }

    public function test_uses_only_the_first_valid_email_when_the_customer_has_several(): void
    {
        $this->assertSame('a@x.it', ZammadApiService::firstValidEmail('a@x.it; b@x.it'));
        $this->assertSame('b@x.it', ZammadApiService::firstValidEmail('non-valida ; b@x.it,'));
        $this->assertNull(ZammadApiService::firstValidEmail('senza chiocciola'));
        $this->assertNull(ZammadApiService::firstValidEmail(null));
    }

    public function test_updates_only_the_segreteria_contact_with_the_current_customer_data(): void
    {
        config(['services.zammad.url' => 'https://zeniith.zammad.example', 'services.zammad.token' => 'secret-token']);
        $customer = Customer::factory()->create(['name' => 'De Prova S.r.l.', 'email' => 'nuova@deprova.example', 'phone' => '0819999999']);
        $customer->forceFill(['zammad_organization_id' => 42])->saveQuietly();

        Http::fake([
            'https://zeniith.zammad.example/api/v1/organizations/42' => Http::response(['id' => 42, 'member_ids' => [5, 6]]),
            'https://zeniith.zammad.example/api/v1/users/5' => Http::sequence()
                ->push(['id' => 5, 'firstname' => 'Mario', 'lastname' => 'Rossi'])
                ->push(['id' => 5], 200),
            'https://zeniith.zammad.example/api/v1/users/6' => Http::sequence()
                ->push(['id' => 6, 'firstname' => 'Segreteria', 'lastname' => 'De Prova'])
                ->push(['id' => 6], 200),
        ]);

        $this->service()->syncSecretaryContact($customer);

        Http::assertSent(fn ($request) => $request->method() === 'PUT'
            && $request->url() === 'https://zeniith.zammad.example/api/v1/users/6'
            && $request['email'] === 'nuova@deprova.example'
            && $request['phone'] === '0819999999'
            && $request['lastname'] === 'De Prova S.r.l.');
        Http::assertNotSent(fn ($request) => $request->method() === 'PUT' && str_ends_with($request->url(), '/users/5'));
    }

    public function test_does_not_create_a_contact_when_only_linking_an_existing_organization(): void
    {
        config(['services.zammad.url' => 'https://zeniith.zammad.example', 'services.zammad.token' => 'secret-token']);
        $customer = Customer::factory()->create(['name' => 'Alfanet SRL', 'email' => 'info@alfanet.example']);

        Http::fake(['https://zeniith.zammad.example/api/v1/organizations?*' => Http::response([['id' => 7, 'name' => 'Alfanet s.r.l']])]);

        $this->service()->syncOrganization($customer);

        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/users'));
    }

    public function test_never_throws_when_zammad_is_unreachable(): void
    {
        config(['services.zammad.url' => 'https://zeniith.zammad.example', 'services.zammad.token' => 'secret-token']);
        $customer = Customer::factory()->create();
        Http::fake(fn () => throw new ConnectionException('timeout'));

        $this->service()->syncOrganization($customer);

        $this->assertNull($customer->fresh()->zammad_organization_id);
    }

    public function test_logs_failed_responses_without_the_customer_response_body(): void
    {
        config(['services.zammad.url' => 'https://zeniith.zammad.example', 'services.zammad.token' => 'secret-token']);
        Log::spy();
        Http::fake(['https://zeniith.zammad.example/api/v1/tickets/search*' => Http::response([
            'error' => 'customer@example.com',
        ], 422)]);

        $this->assertSame([], $this->service()->tickets());

        Log::shouldHaveReceived('warning')->once()->withArgs(function (string $message, array $context): bool {
            return $message === 'Zammad ha risposto con un errore.'
                && filled($context['request_id'] ?? null)
                && $context['action'] === 'GET tickets/search'
                && $context['status'] === 422
                && ! array_key_exists('body', $context);
        });
    }
}
