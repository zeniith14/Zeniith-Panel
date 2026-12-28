<?php

namespace Tests\Feature\Console;

use App\Models\Customer;
use App\Models\CustomerSite;
use Modules\DaneaSync\Models\DaneaCustomerProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CreateZammadSecretaryContactsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.zammad.url' => 'https://zammad.example',
            'services.zammad.token' => 'secret-token',
        ]);
    }

    public function test_does_nothing_when_zammad_is_not_configured(): void
    {
        config(['services.zammad.url' => null, 'services.zammad.token' => null]);
        Customer::factory()->create()->forceFill(['zammad_organization_id' => 1])->saveQuietly();

        $this->artisan('zammad:create-secretary-contacts')->assertFailed();

        Http::assertNothingSent();
    }

    public function test_ignores_customers_without_a_zammad_organization(): void
    {
        Customer::factory()->create(['email' => 'x@example.test']);

        $this->artisan('zammad:create-secretary-contacts')->assertSuccessful();

        Http::assertNothingSent();
    }

    /**
     * Password diversa e casuale per ogni cliente (mai la stessa per
     * tutti) - richiesto esplicitamente dopo aver segnalato il rischio di
     * una password condivisa (un cliente potrebbe entrare nel portale di
     * un altro).
     */
    /**
     * Nome "Segreteria", cognome = ragione sociale del cliente ("De Prova
     * S.r.l."): cosi si vede in Zammad.
     */
    public function test_creates_a_contact_named_after_the_company_with_a_random_password_using_the_organization_address(): void
    {
        $customer = Customer::factory()->create(['name' => 'De Prova S.r.l.', 'email' => 'info@deprova.example', 'phone' => '0811234567']);
        $customer->forceFill(['zammad_organization_id' => 42])->saveQuietly();
        CustomerSite::factory()->for($customer)->create([
            'site_type' => 'operational', 'address' => 'Via Roma 1', 'postal_code' => '80100', 'city' => 'Napoli', 'province' => 'NA', 'country' => 'Italia',
        ]);
        Http::fake([
            'https://zammad.example/api/v1/organizations/42' => Http::response(['id' => 42, 'member_ids' => []]),
            'https://zammad.example/api/v1/users' => Http::response(['id' => 9], 201),
        ]);

        $this->artisan('zammad:create-secretary-contacts')->assertSuccessful();

        Http::assertSent(function ($request) {
            return $request->url() === 'https://zammad.example/api/v1/users'
                && $request['firstname'] === 'Segreteria'
                && $request['lastname'] === 'De Prova S.r.l.'
                && $request['email'] === 'info@deprova.example'
                && $request['phone'] === '0811234567'
                && $request['address'] === 'Via Roma 1, 80100, Napoli, NA, Italia'
                && $request['organization_id'] === 42
                && $request['roles'] === ['Customer']
                && is_string($request['password'])
                && strlen($request['password']) >= 16;
        });
    }

    public function test_falls_back_to_the_danea_profile_email_and_phone_when_the_customer_has_none(): void
    {
        $customer = Customer::factory()->create(['name' => 'Cliente Danea', 'email' => null, 'phone' => null]);
        $customer->forceFill(['zammad_organization_id' => 7])->saveQuietly();
        DaneaCustomerProfile::factory()->for($customer)->create(['email' => 'danea@example.test', 'phone' => '0912345678']);
        Http::fake([
            'https://zammad.example/api/v1/organizations/7' => Http::response(['id' => 7, 'member_ids' => []]),
            'https://zammad.example/api/v1/users' => Http::response(['id' => 10], 201),
        ]);

        $this->artisan('zammad:create-secretary-contacts')->assertSuccessful();

        Http::assertSent(fn ($request) => $request->method() === 'POST' && $request['email'] === 'danea@example.test' && $request['phone'] === '0912345678');
    }

    public function test_skips_a_customer_with_no_email_anywhere(): void
    {
        $customer = Customer::factory()->create(['email' => null]);
        $customer->forceFill(['zammad_organization_id' => 7])->saveQuietly();

        $this->artisan('zammad:create-secretary-contacts')->assertSuccessful();

        Http::assertNothingSent();
    }

    public function test_dry_run_does_not_call_zammad(): void
    {
        $customer = Customer::factory()->create(['email' => 'x@example.test']);
        $customer->forceFill(['zammad_organization_id' => 7])->saveQuietly();

        Http::fake(['https://zammad.example/api/v1/organizations/7' => Http::response(['id' => 7, 'member_ids' => []])]);

        $this->artisan('zammad:create-secretary-contacts --dry-run')->assertSuccessful();

        Http::assertNotSent(fn ($request) => $request->method() === 'POST');
    }

    public function test_skips_an_organization_that_already_has_a_user(): void
    {
        $customer = Customer::factory()->create(['email' => 'x@example.test']);
        $customer->forceFill(['zammad_organization_id' => 7])->saveQuietly();
        Http::fake(['https://zammad.example/api/v1/organizations/7' => Http::response(['id' => 7, 'member_ids' => [3]])]);

        $this->artisan('zammad:create-secretary-contacts')->assertSuccessful();

        Http::assertNotSent(fn ($request) => $request->method() === 'POST');
    }
}
