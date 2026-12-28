<?php

namespace Tests\Feature\Api;

use App\Actions\FindCustomerByPhone;
use App\Actions\FindCustomerBySpokenName;
use App\Contracts\TicketDesk;
use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\User;
use App\Support\CustomerExtensions\CustomerExtensionRegistry;
use App\Support\NewTicket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Modules\DaneaSync\Models\DaneaCustomerContact;
use Modules\DaneaSync\Models\DaneaCustomerProfile;
use Tests\TestCase;

class VoiceAssistantControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config([
            'services.voice_ai.token' => 'voice-token',
        ]);
    }

    public function test_endpoints_require_the_bearer_token(): void
    {
        $this->postJson(route('api.voice.find-customer'), ['name' => 'Rossi'])->assertUnauthorized();
        $this->postJson(route('api.voice.find-customer-by-phone'), ['phone' => '0811234567'])->assertUnauthorized();
        $this->postJson(route('api.voice.tickets'), [])->assertUnauthorized();
        $this->postJson(route('api.voice.find-operator'), ['name' => 'Operatore'])->assertUnauthorized();
        $this->postJson(route('api.voice.secretary-tickets'), [])->assertUnauthorized();
    }

    public function test_finds_a_customer_ignoring_legal_form_case_and_punctuation(): void
    {
        $customer = Customer::factory()->create(['status' => 'active', 'name' => '2B Forniture s.r.l.']);
        Customer::factory()->create(['status' => 'active', 'name' => 'Rossi Costruzioni Spa']);
        CustomerSite::factory()->create(['customer_id' => $customer->id, 'name' => 'Sede Esempio', 'city' => 'Esempio']);

        $this->withToken('voice-token')
            ->postJson(route('api.voice.find-customer'), ['name' => 'sono della 2 B forniture'])
            ->assertOk()
            ->assertJsonPath('status', 'found')
            ->assertJsonPath('matches.0.customer_id', $customer->id)
            ->assertJsonPath('matches.0.sites.0.label', 'Sede Esempio');
    }

    public function test_finds_a_customer_when_speech_recognition_joins_or_pads_the_name(): void
    {
        $customer = Customer::factory()->create(['status' => 'active', 'name' => 'DE PROVA S.R.L.']);
        Customer::factory()->create(['status' => 'active', 'name' => 'Rossi Costruzioni Spa']);

        foreach (['Sono DEPROVA.', 'Ciao con De Prova!', 'pronto, sono De Prova'] as $spoken) {
            $this->withToken('voice-token')
                ->postJson(route('api.voice.find-customer'), ['name' => $spoken])
                ->assertOk()
                ->assertJsonPath('status', 'found')
                ->assertJsonPath('matches.0.customer_id', $customer->id);
        }
    }

    public function test_finds_the_customer_from_the_caller_number_in_any_format(): void
    {
        $customer = Customer::factory()->create(['status' => 'active', 'name' => 'De Prova S.R.L.', 'phone' => '081 123 4567']);
        CustomerSite::factory()->create(['customer_id' => $customer->id, 'name' => 'Sede Aversa', 'city' => 'Aversa']);
        Customer::factory()->create(['status' => 'active', 'name' => 'Altro Cliente', 'phone' => '081 999 9999']);

        foreach (['0811234567', '+39 081 1234567', '0039 081-1234567', '081/1234567'] as $number) {
            $this->withToken('voice-token')
                ->postJson(route('api.voice.find-customer-by-phone'), ['phone' => $number])
                ->assertOk()
                ->assertJsonPath('status', 'found')
                ->assertJsonPath('matches.0.customer_id', $customer->id)
                ->assertJsonPath('matches.0.name', 'De Prova S.R.L.')
                ->assertJsonPath('matches.0.sites.0.label', 'Sede Aversa');
        }
    }

    public function test_finds_the_customer_from_a_mobile_of_the_danea_profile_or_a_contact(): void
    {
        $byProfile = Customer::factory()->create(['status' => 'active', 'phone' => null]);
        DaneaCustomerProfile::factory()->create(['customer_id' => $byProfile->id, 'phone' => null, 'mobile' => '333 111 2222']);
        $byContact = Customer::factory()->create(['status' => 'active', 'phone' => null]);
        DaneaCustomerContact::factory()->create(['customer_id' => $byContact->id, 'phone' => '081 555 0000 / 340 777 8888', 'mobile' => null]);

        $this->withToken('voice-token')
            ->postJson(route('api.voice.find-customer-by-phone'), ['phone' => '+393331112222'])
            ->assertOk()
            ->assertJsonPath('matches.0.customer_id', $byProfile->id);

        $this->withToken('voice-token')
            ->postJson(route('api.voice.find-customer-by-phone'), ['phone' => '3407778888'])
            ->assertOk()
            ->assertJsonPath('matches.0.customer_id', $byContact->id);
    }

    public function test_a_number_shared_by_two_customers_is_ambiguous(): void
    {
        Customer::factory()->create(['status' => 'active', 'phone' => '081 123 4567']);
        Customer::factory()->create(['status' => 'active', 'phone' => '0811234567']);

        $this->withToken('voice-token')
            ->postJson(route('api.voice.find-customer-by-phone'), ['phone' => '0811234567'])
            ->assertOk()
            ->assertJsonPath('status', 'ambiguous')
            ->assertJsonCount(2, 'matches');
    }

    public function test_unknown_hidden_or_too_short_numbers_match_nobody(): void
    {
        Customer::factory()->create(['status' => 'active', 'phone' => '081 123 4567']);

        foreach (['0819999999', 'anonymous', '', '402', '+39'] as $number) {
            $this->withToken('voice-token')
                ->postJson(route('api.voice.find-customer-by-phone'), ['phone' => $number])
                ->assertOk()
                ->assertJsonPath('status', 'none')
                ->assertJsonCount(0, 'matches');
        }
    }

    public function test_a_three_digit_internal_number_matches_only_when_it_is_exactly_the_stored_one(): void
    {
        $customer = Customer::factory()->create(['status' => 'active', 'phone' => '206']);
        Customer::factory()->create(['status' => 'active', 'phone' => '081 206 0000']);

        $this->withToken('voice-token')
            ->postJson(route('api.voice.find-customer-by-phone'), ['phone' => '206'])
            ->assertOk()
            ->assertJsonPath('status', 'found')
            ->assertJsonPath('matches.0.customer_id', $customer->id);

        $this->withToken('voice-token')
            ->postJson(route('api.voice.find-customer-by-phone'), ['phone' => '207'])
            ->assertOk()
            ->assertJsonPath('status', 'none');
    }

    public function test_without_plugins_customers_are_still_found_by_their_own_name_and_phone(): void
    {
        $customer = Customer::factory()->create(['name' => 'Officina Bianchi', 'phone' => '080 1234567', 'status' => 'active']);
        DaneaCustomerContact::factory()->create(['customer_id' => $customer->id, 'name' => 'Referente Verdi', 'mobile' => '333 9999999']);
        // Plugin spento: nessuno registra estensioni.
        $this->app->instance(CustomerExtensionRegistry::class, new CustomerExtensionRegistry($this->app));

        $this->assertSame([$customer->id], collect(app(FindCustomerByPhone::class)('+39 080 1234567')['customers'])->pluck('id')->all());
        $this->assertSame('found', app(FindCustomerBySpokenName::class)('officina bianchi')['status']);
        $this->assertSame('none', app(FindCustomerByPhone::class)('333 9999999')['status']);
        $this->assertSame('none', app(FindCustomerBySpokenName::class)('referente verdi')['status']);
    }

    public function test_archived_customers_are_not_matched_by_phone(): void
    {
        Customer::factory()->create(['phone' => '081 123 4567', 'status' => 'archived']);

        $this->withToken('voice-token')
            ->postJson(route('api.voice.find-customer-by-phone'), ['phone' => '0811234567'])
            ->assertOk()
            ->assertJsonPath('status', 'none');
    }

    public function test_finds_a_customer_from_the_name_of_a_contact(): void
    {
        $customer = Customer::factory()->create(['status' => 'active', 'name' => 'Azienda Agricola Bianchi']);
        DaneaCustomerContact::factory()->create(['customer_id' => $customer->id, 'name' => 'Mario Verdi']);

        $this->withToken('voice-token')
            ->postJson(route('api.voice.find-customer'), ['name' => 'Verdi Mario'])
            ->assertOk()
            ->assertJsonPath('status', 'found')
            ->assertJsonPath('matches.0.customer_id', $customer->id);
    }

    public function test_reports_ambiguous_and_missing_customers(): void
    {
        Customer::factory()->create(['status' => 'active', 'name' => 'Elettrica Sud Srl']);
        Customer::factory()->create(['status' => 'active', 'name' => 'Elettrica Nord Srl']);

        $this->withToken('voice-token')
            ->postJson(route('api.voice.find-customer'), ['name' => 'Elettrica'])
            ->assertOk()
            ->assertJsonPath('status', 'ambiguous')
            ->assertJsonCount(2, 'matches');

        $this->withToken('voice-token')
            ->postJson(route('api.voice.find-customer'), ['name' => 'Pasticceria Esempio'])
            ->assertOk()
            ->assertJsonPath('status', 'none')
            ->assertJsonCount(0, 'matches');
    }

    public function test_opens_the_ticket_with_the_fixed_values(): void
    {
        [$customer, $site] = $this->customerWithSite();
        $operator = User::factory()->create(['name' => 'Anna Esposito']);
        config(['services.voice_ai.ticket_type' => 'Guasto', 'services.voice_ai.ticket_assignee' => 'Anna Esposito']);
        $desk = $this->fakeDesk();

        $this->withToken('voice-token')->postJson(route('api.voice.tickets'), $this->ticketPayload($customer, $site))
            ->assertCreated()
            ->assertExactJson(['ticket_id' => 501, 'ticket_number' => 'TK-2026-000501', 'warnings' => []]);

        $this->assertTrue($desk->opened->customer->is($customer));
        $this->assertTrue($desk->opened->site->is($site));
        $this->assertTrue($desk->opened->assignee->is($operator));
        $this->assertSame(['voice', 'Guasto', 'remote'], [$desk->opened->channel, $desk->opened->type, $desk->opened->interventionMode]);
        $this->assertStringContainsString('Problema internet (chiamata AI) - 2B Forniture', $desk->opened->title);
        $this->assertSame("CLIENTE: ciao\nASSISTENTE: buongiorno", $desk->opened->textAttachment['content']);
    }

    public function test_ticket_routes_say_so_when_no_ticketing_plugin_is_active(): void
    {
        [$customer, $site] = $this->customerWithSite();
        $this->app->offsetUnset(TicketDesk::class);

        $this->withToken('voice-token')->postJson(route('api.voice.tickets'), $this->ticketPayload($customer, $site))
            ->assertUnprocessable()->assertJsonPath('message', 'ticketing_not_available');
        $this->withToken('voice-token')->postJson(route('api.voice.secretary-tickets'), ['customer_id' => $customer->id, 'title' => 'Prova'])
            ->assertUnprocessable()->assertJsonPath('message', 'ticketing_not_available');
    }

    public function test_reports_a_gateway_error_when_the_ticket_is_not_created(): void
    {
        [$customer, $site] = $this->customerWithSite();
        $this->mock(TicketDesk::class)->shouldReceive('open')->andThrow(new \RuntimeException('database'));

        $this->withToken('voice-token')->postJson(route('api.voice.tickets'), $this->ticketPayload($customer, $site))
            ->assertStatus(502)
            ->assertJsonPath('message', 'ticket_not_created');
    }

    public function test_site_must_belong_to_the_customer(): void
    {
        [$customer] = $this->customerWithSite();
        $otherSite = CustomerSite::factory()->create();

        $this->withToken('voice-token')->postJson(route('api.voice.tickets'), $this->ticketPayload($customer, $otherSite))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('customer_site_id');
    }

    public function test_finds_an_operator_by_spoken_name_unless_it_is_ambiguous(): void
    {
        $anna = User::factory()->create(['name' => 'Anna Esposito']);
        User::factory()->create(['name' => 'Marco Esposito']);

        foreach (['anna', 'Esposito Anna'] as $spoken) {
            $this->withToken('voice-token')->postJson(route('api.voice.find-operator'), ['name' => $spoken])
                ->assertOk()
                ->assertExactJson(['status' => 'found', 'operator' => ['id' => $anna->id, 'name' => 'Anna Esposito']]);
        }
        foreach (['Esposito', 'Nessuno'] as $spoken) {
            $this->withToken('voice-token')->postJson(route('api.voice.find-operator'), ['name' => $spoken])
                ->assertOk()->assertExactJson(['status' => 'none']);
        }
    }

    public function test_secretary_opens_a_ticket_with_what_was_dictated(): void
    {
        [$customer] = $this->customerWithSite();
        $operator = User::factory()->create(['name' => 'Anna Esposito']);
        $desk = $this->fakeDesk();

        $this->withToken('voice-token')
            ->postJson(route('api.voice.secretary-tickets'), [
                'customer_id' => $customer->id,
                'title' => 'Attivazione nuova linea',
                'description' => 'Il cliente vuole la fibra nella sede nuova',
                'owner_name' => 'Anna',
                'intervention_mode' => 'in_sede',
            ])
            ->assertCreated()
            ->assertJsonPath('warnings', []);

        $this->assertSame('Attivazione nuova linea', $desk->opened->title);
        $this->assertStringContainsString('Il cliente vuole la fibra nella sede nuova', $desk->opened->description);
        $this->assertTrue($desk->opened->assignee->is($operator));
        $this->assertSame('on_site', $desk->opened->interventionMode);
    }

    public function test_secretary_ticket_without_a_recognized_owner_is_still_created_unassigned(): void
    {
        [$customer] = $this->customerWithSite();
        $desk = $this->fakeDesk();

        $this->withToken('voice-token')
            ->postJson(route('api.voice.secretary-tickets'), [
                'customer_id' => $customer->id,
                'title' => 'Attivazione nuova linea',
                'owner_name' => 'Un Nome Inesistente',
            ])
            ->assertCreated()
            ->assertJsonPath('warnings', ['owner_not_found']);

        $this->assertNull($desk->opened->assignee);
        $this->assertNull($desk->opened->interventionMode);
    }

    public function test_secretary_ticket_rejects_an_unknown_intervention_mode(): void
    {
        [$customer] = $this->customerWithSite();

        $this->withToken('voice-token')
            ->postJson(route('api.voice.secretary-tickets'), [
                'customer_id' => $customer->id,
                'title' => 'Attivazione nuova linea',
                'intervention_mode' => 'telefonico',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('intervention_mode');
    }

    public function test_secretary_ticket_fails_fast_for_an_unknown_customer(): void
    {
        $this->withToken('voice-token')
            ->postJson(route('api.voice.secretary-tickets'), [
                'customer_id' => 999999,
                'title' => 'Attivazione nuova linea',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('customer_id');
    }

    /** @return array{0: Customer, 1: CustomerSite} */
    private function customerWithSite(): array
    {
        $customer = Customer::factory()->create(['status' => 'active', 'name' => '2B Forniture s.r.l.', 'email' => 'cliente@example.test']);
        $site = CustomerSite::factory()->create(['customer_id' => $customer->id]);

        return [$customer, $site];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function ticketPayload(Customer $customer, CustomerSite $site, array $overrides = []): array
    {
        return array_merge([
            'customer_id' => $customer->id,
            'customer_site_id' => $site->id,
            'summary' => 'Il cliente non riesce a navigare da stamattina.',
            'transcript' => "CLIENTE: ciao\nASSISTENTE: buongiorno",
            'general_internet_outage' => true,
        ], $overrides);
    }

    /** Assistenza finta che ricorda l'ultima richiesta ricevuta. */
    private function fakeDesk(): TicketDesk
    {
        $desk = new class implements TicketDesk
        {
            public ?NewTicket $opened = null;

            public function open(NewTicket $ticket): array
            {
                $this->opened = $ticket;

                return ['ticket_id' => 501, 'ticket_number' => 'TK-2026-000501', 'warnings' => []];
            }

            public function counts(User $user): array
            {
                return ['open' => 0, 'mine' => 0, 'unassigned' => 0, 'late' => 0];
            }
        };
        $this->app->instance(TicketDesk::class, $desk);

        return $desk;
    }
}
