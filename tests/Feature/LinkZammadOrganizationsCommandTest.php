<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Support\Zammad\OrganizationMatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LinkZammadOrganizationsCommandTest extends TestCase
{
    use RefreshDatabase;

    private function fakeZammad(): void
    {
        config(['services.zammad.url' => 'https://zeniith.zammad.example', 'services.zammad.token' => 'secret-token']);

        Http::fake(['https://zeniith.zammad.example/api/v1/organizations?*' => Http::response([
            ['id' => 1, 'name' => 'Betacom'],
            ['id' => 2, 'name' => 'Alfanet s.r.l'],
            ['id' => 3, 'name' => 'Alfanet SRL'],
            ['id' => 4, 'name' => 'Delta'],
            ['id' => 5, 'name' => 'Aerosoft Vincenzo tecfi'],
        ])]);
    }

    public function test_key_ignores_case_punctuation_and_legal_form(): void
    {
        $this->assertSame(OrganizationMatcher::key('A.B.C.'), OrganizationMatcher::key('ABC'));
        $this->assertSame(OrganizationMatcher::key('Alfanet s.r.l'), OrganizationMatcher::key('ALFANET SRL'));
        $this->assertNotSame(OrganizationMatcher::key('Ex.co'), OrganizationMatcher::key('Ex. Co. Engineering s.r.l.'));
    }

    public function test_dry_run_writes_nothing(): void
    {
        $this->fakeZammad();
        $customer = Customer::factory()->create(['name' => 'BETACOM']);

        $this->artisan('zammad:link-organizations')->assertSuccessful();

        $this->assertNull($customer->fresh()->zammad_organization_id);
        Http::assertNotSent(fn ($request) => $request->method() !== 'GET');
    }

    public function test_apply_links_only_exact_matches_and_never_ambiguous_or_similar_ones(): void
    {
        $this->fakeZammad();
        $exact = Customer::factory()->create(['name' => 'BETACOM']);
        $ambiguous = Customer::factory()->create(['name' => 'Alfanet']);
        $similar = Customer::factory()->create(['name' => 'Gammasoft Delta']);
        $unknown = Customer::factory()->create(['name' => 'Nuovo Cliente']);

        $this->artisan('zammad:link-organizations --apply')->assertSuccessful();

        $this->assertSame(1, $exact->fresh()->zammad_organization_id);
        $this->assertNull($ambiguous->fresh()->zammad_organization_id);
        $this->assertNull($similar->fresh()->zammad_organization_id);
        $this->assertNull($unknown->fresh()->zammad_organization_id);
        Http::assertNotSent(fn ($request) => $request->method() !== 'GET');
    }

    public function test_manual_map_resolves_an_ambiguous_customer(): void
    {
        $this->fakeZammad();
        $customer = Customer::factory()->create(['name' => 'Alfanet']);

        $this->artisan("zammad:link-organizations --apply --map={$customer->id}=3")->assertSuccessful();

        $this->assertSame(3, $customer->fresh()->zammad_organization_id);
    }

    public function test_reset_clears_stale_ids_from_the_test_zammad(): void
    {
        $this->fakeZammad();
        $customer = Customer::factory()->create(['name' => 'Cliente Sconosciuto']);
        $customer->forceFill(['zammad_organization_id' => 999])->saveQuietly();

        $this->artisan('zammad:link-organizations --apply --reset')->assertSuccessful();

        $this->assertNull($customer->fresh()->zammad_organization_id);
    }

    public function test_a_manual_choice_wins_when_two_customers_point_to_the_same_organization(): void
    {
        $this->fakeZammad();
        $chosen = Customer::factory()->create(['name' => 'Betacom S.R.L.']);
        $other = Customer::factory()->create(['name' => 'BETACOM SRL']);

        $this->artisan("zammad:link-organizations --apply --map={$chosen->id}=1")->assertSuccessful();

        $this->assertSame(1, $chosen->fresh()->zammad_organization_id);
        $this->assertNull($other->fresh()->zammad_organization_id);
    }

    public function test_two_exact_customers_on_the_same_organization_are_both_left_unlinked(): void
    {
        $this->fakeZammad();
        $first = Customer::factory()->create(['name' => 'Betacom S.R.L.']);
        $second = Customer::factory()->create(['name' => 'BETACOM SRL']);

        $this->artisan('zammad:link-organizations --apply')->assertSuccessful();

        $this->assertNull($first->fresh()->zammad_organization_id);
        $this->assertNull($second->fresh()->zammad_organization_id);
    }

    public function test_sync_command_creates_missing_organizations_once_and_links_existing_ones(): void
    {
        config(['services.zammad.url' => 'https://zeniith.zammad.example', 'services.zammad.token' => 'secret-token']);
        Http::fake([
            'https://zeniith.zammad.example/api/v1/organizations?*' => Http::response([['id' => 1, 'name' => 'Betacom']]),
            'https://zeniith.zammad.example/api/v1/organizations' => Http::sequence()
                ->push(['id' => 50, 'name' => 'Paolo Bianchi'], 201),
        ]);
        $existing = Customer::factory()->create(['name' => 'Betacom S.R.L.']);
        $first = Customer::factory()->create(['name' => 'Paolo Bianchi']);
        $second = Customer::factory()->create(['name' => 'Paolo Bianchi']);

        $this->artisan('zammad:sync-organizations --apply')->assertSuccessful();

        $this->assertSame(1, $existing->fresh()->zammad_organization_id);
        $this->assertSame(50, $first->fresh()->zammad_organization_id);
        $this->assertSame(50, $second->fresh()->zammad_organization_id);
        Http::assertSent(fn ($request) => $request->method() === 'POST' && $request->url() === 'https://zeniith.zammad.example/api/v1/organizations' && $request['name'] === 'Paolo Bianchi');
    }

    public function test_sync_command_dry_run_sends_nothing(): void
    {
        $this->fakeZammad();
        Customer::factory()->create(['name' => 'Nuovo Cliente']);

        $this->artisan('zammad:sync-organizations')->assertSuccessful();

        Http::assertNothingSent();
    }
}
