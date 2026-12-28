<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerSite;
use Modules\VoipUcm\Models\UcmExtension;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CustomerSiteUcmControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_with_clients_edit_can_configure_the_ucm_of_a_site(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create();

        $response = $this->actingAs($admin)->patch(route('clients.sites.ucm.update', [$customer, $site]), [
            'ucm_url' => '192.0.2.23',
            'ucm_port' => 8080,
            'ucm_api_port' => 8089,
            'ucm_username' => 'api',
            'ucm_password' => 'secret',
        ]);

        $response->assertRedirect(route('clients.show', $customer));
        $this->assertDatabaseHas('customer_sites', [
            'id' => $site->id,
            'ucm_url' => '192.0.2.23',
            'ucm_port' => 8080,
            'ucm_api_port' => 8089,
            'ucm_username' => 'api',
        ]);
        $this->assertSame('secret', $site->fresh()->ucm_password);
    }

    public function test_a_user_without_clients_edit_cannot_configure_the_ucm(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('clients.view');
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create();

        $response = $this->actingAs($user)->patch(route('clients.sites.ucm.update', [$customer, $site]), [
            'ucm_url' => 'non-autorizzato',
        ]);

        $response->assertForbidden();
        $this->assertDatabaseMissing('customer_sites', ['id' => $site->id, 'ucm_url' => 'non-autorizzato']);
    }

    public function test_leaving_the_ucm_password_blank_does_not_erase_the_saved_one(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create(['ucm_password' => 'password-segreta']);

        $this->actingAs($admin)->patch(route('clients.sites.ucm.update', [$customer, $site]), [
            'ucm_url' => 'aggiornato',
            'ucm_password' => '',
        ]);

        $this->assertSame('password-segreta', $site->fresh()->ucm_password);
    }

    public function test_extensions_page_shows_live_extensions(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'ucm_url' => '192.0.2.23', 'ucm_api_port' => 8089, 'ucm_username' => 'api', 'ucm_password' => 'secret',
        ]);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"challenge"') => Http::response(['response' => ['challenge' => '123'], 'status' => 0]),
            str_contains($request->body(), '"login"') => Http::response(['response' => ['cookie' => 'sid123'], 'status' => 0]),
            str_contains($request->body(), '"listAccount"') => Http::response(['response' => ['account' => [
                ['extension' => '201', 'fullname' => 'Mario Rossi', 'status' => 'Idle', 'addr' => '192.168.16.50:5060'],
            ]], 'status' => 0]),
            default => Http::response([], 500),
        });

        $response = $this->actingAs($admin)->get(route('clients.sites.ucm-extensions', [$customer, $site]));

        $response->assertOk();
        $response->assertSee('201');
        $response->assertSee('Mario Rossi');
    }

    public function test_saving_extensions_creates_and_updates_the_mapping(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create();

        $this->actingAs($admin)->post(route('clients.sites.ucm-extensions.update', [$customer, $site]), [
            'extensions' => [
                '201' => ['employee_name' => 'Mario Rossi'],
                '202' => ['employee_name' => ''],
            ],
        ]);

        $this->assertDatabaseHas('ucm_extensions', [
            'customer_site_id' => $site->id,
            'extension' => '201',
            'employee_name' => 'Mario Rossi',
        ]);
        // Un interno senza nome dipendente non va salvato come mappatura.
        $this->assertDatabaseMissing('ucm_extensions', ['customer_site_id' => $site->id, 'extension' => '202']);
    }

    public function test_saving_extensions_removes_a_mapping_whose_employee_name_is_cleared(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create();
        UcmExtension::query()->create(['customer_site_id' => $site->id, 'extension' => '201', 'employee_name' => 'Mario Rossi']);

        $this->actingAs($admin)->post(route('clients.sites.ucm-extensions.update', [$customer, $site]), [
            'extensions' => ['201' => ['employee_name' => '']],
        ]);

        $this->assertDatabaseMissing('ucm_extensions', ['customer_site_id' => $site->id, 'extension' => '201']);
    }
}
