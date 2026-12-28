<?php

namespace Tests\Feature\Api;

use App\Models\Customer;
use App\Models\CustomerSite;
use Modules\DaneaSync\Models\DaneaCustomerContact;
use Modules\DaneaSync\Models\DaneaCustomerProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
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
            'services.zammad.url' => 'https://zammad.example',
            'services.zammad.token' => 'secret-token',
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
        $customer = Customer::factory()->create(['name' => '2B Forniture s.r.l.']);
        Customer::factory()->create(['name' => 'Rossi Costruzioni Spa']);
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
        $customer = Customer::factory()->create(['name' => 'DE PROVA S.R.L.']);
        Customer::factory()->create(['name' => 'Rossi Costruzioni Spa']);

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
        $customer = Customer::factory()->create(['name' => 'De Prova S.R.L.', 'phone' => '081 123 4567']);
        CustomerSite::factory()->create(['customer_id' => $customer->id, 'name' => 'Sede Aversa', 'city' => 'Aversa']);
        Customer::factory()->create(['name' => 'Altro Cliente', 'phone' => '081 999 9999']);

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
        $byProfile = Customer::factory()->create(['phone' => null]);
        DaneaCustomerProfile::factory()->create(['customer_id' => $byProfile->id, 'phone' => null, 'mobile' => '333 111 2222']);
        $byContact = Customer::factory()->create(['phone' => null]);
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
        Customer::factory()->create(['phone' => '081 123 4567']);
        Customer::factory()->create(['phone' => '0811234567']);

        $this->withToken('voice-token')
            ->postJson(route('api.voice.find-customer-by-phone'), ['phone' => '0811234567'])
            ->assertOk()
            ->assertJsonPath('status', 'ambiguous')
            ->assertJsonCount(2, 'matches');
    }

    public function test_unknown_hidden_or_too_short_numbers_match_nobody(): void
    {
        Customer::factory()->create(['phone' => '081 123 4567']);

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
        $customer = Customer::factory()->create(['phone' => '206']);
        Customer::factory()->create(['phone' => '081 206 0000']);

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

    public function test_customers_excluded_from_danea_are_not_matched_by_phone(): void
    {
        Customer::factory()->create(['phone' => '081 123 4567', 'danea_excluded_at' => now()]);

        $this->withToken('voice-token')
            ->postJson(route('api.voice.find-customer-by-phone'), ['phone' => '0811234567'])
            ->assertOk()
            ->assertJsonPath('status', 'none');
    }

    public function test_finds_a_customer_from_the_name_of_a_contact(): void
    {
        $customer = Customer::factory()->create(['name' => 'Azienda Agricola Bianchi']);
        DaneaCustomerContact::factory()->create(['customer_id' => $customer->id, 'name' => 'Mario Verdi']);

        $this->withToken('voice-token')
            ->postJson(route('api.voice.find-customer'), ['name' => 'Verdi Mario'])
            ->assertOk()
            ->assertJsonPath('status', 'found')
            ->assertJsonPath('matches.0.customer_id', $customer->id);
    }

    public function test_reports_ambiguous_and_missing_customers(): void
    {
        Customer::factory()->create(['name' => 'Elettrica Sud Srl']);
        Customer::factory()->create(['name' => 'Elettrica Nord Srl']);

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
        $this->fakeZammad();

        $this->withToken('voice-token')->postJson(route('api.voice.tickets'), $this->ticketPayload($customer, $site))
            ->assertCreated()
            ->assertJsonPath('ticket_id', 501)
            ->assertJsonPath('ticket_number', '260501')
            ->assertJsonPath('warnings', []);

        Http::assertSent(fn ($request): bool => $request->url() === 'https://zammad.example/api/v1/tickets'
            && $request['group'] === 'Operatori'
            && $request['owner_id'] === 3
            && $request['state'] === 'open'
            && $request['priority'] === '2 normal'
            // Il contatto è quello che l'organizzazione ha già su Zammad.
            && $request['customer_id'] === 9
            && $request['organization_id'] === 42
            && $request['zn_tipo_ticket'] === 'tipo_internet'
            && $request['zn_modalita_intervento'] === 'remoto'
            && $request['article']['attachments'][0]['mime-type'] === 'text/plain'
            && base64_decode($request['article']['attachments'][0]['data']) === "CLIENTE: ciao\nASSISTENTE: buongiorno");
    }

    public function test_never_creates_a_contact_or_an_organization_when_they_already_exist(): void
    {
        [$customer, $site] = $this->customerWithSite();
        $customer->forceFill(['zammad_organization_id' => 42])->saveQuietly();
        $this->fakeZammad();

        $this->withToken('voice-token')->postJson(route('api.voice.tickets'), $this->ticketPayload($customer, $site))
            ->assertCreated();

        Http::assertNotSent(fn ($request): bool => $request->method() === 'POST'
            && preg_match('#/api/v1/(users|organizations)$#', $request->url()) === 1);
        Http::assertNotSent(fn ($request): bool => is_string($request['customer_id'] ?? null)
            && str_starts_with($request['customer_id'], 'guess:'));
    }

    public function test_uses_the_first_active_contact_of_the_organization(): void
    {
        [$customer, $site] = $this->customerWithSite();
        $this->fakeZammad(members: [7, 8, 9], users: [
            7 => ['id' => 7, 'active' => false],
            8 => ['id' => 8, 'active' => true],
            9 => ['id' => 9, 'active' => true],
        ]);

        $this->withToken('voice-token')->postJson(route('api.voice.tickets'), $this->ticketPayload($customer, $site))
            ->assertCreated();

        Http::assertSent(fn ($request): bool => $request->url() === 'https://zammad.example/api/v1/tickets'
            && $request['customer_id'] === 8);
    }

    public function test_an_organization_without_contacts_cannot_get_a_ticket_and_nothing_is_created(): void
    {
        [$customer, $site] = $this->customerWithSite();
        $this->fakeZammad(members: []);

        $this->withToken('voice-token')->postJson(route('api.voice.tickets'), $this->ticketPayload($customer, $site))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'zammad_contact_not_found');

        Http::assertNotSent(fn ($request): bool => $request->url() === 'https://zammad.example/api/v1/tickets');
    }

    public function test_customer_without_email_still_gets_a_ticket_because_the_contact_comes_from_the_organization(): void
    {
        [$customer, $site] = $this->customerWithSite();
        $customer->forceFill(['email' => null])->save();
        $this->fakeZammad();

        $this->withToken('voice-token')->postJson(route('api.voice.tickets'), $this->ticketPayload($customer, $site))
            ->assertCreated();
    }

    public function test_type_and_mode_are_always_internet_and_remote_and_the_pickup_time_is_not_sent(): void
    {
        [$customer, $site] = $this->customerWithSite();
        $this->fakeZammad();

        // Anche per un problema che non è un guasto internet generale.
        $this->withToken('voice-token')->postJson(route('api.voice.tickets'), $this->ticketPayload($customer, $site, [
            'general_internet_outage' => false,
        ]))->assertCreated();

        Http::assertSent(fn ($request): bool => $request->url() === 'https://zammad.example/api/v1/tickets'
            && $request['zn_tipo_ticket'] === 'tipo_internet'
            && $request['zn_modalita_intervento'] === 'remoto'
            && ! array_key_exists('zn_tempo_presa_in_carico', $request->data()));
    }

    public function test_sends_the_option_key_and_not_the_label_of_the_select_fields(): void
    {
        [$customer, $site] = $this->customerWithSite();
        $this->fakeZammad();

        $this->withToken('voice-token')->postJson(route('api.voice.tickets'), $this->ticketPayload($customer, $site))
            ->assertCreated()
            ->assertJsonPath('warnings', []);

        // Con l'etichetta ("Internet", "Remoto") Zammad lascerebbe i campi vuoti.
        Http::assertNotSent(fn ($request): bool => ($request['zn_tipo_ticket'] ?? null) === 'Internet'
            || ($request['zn_modalita_intervento'] ?? null) === 'Remoto');
    }

    public function test_warns_and_sends_the_plain_text_when_a_select_has_no_matching_option(): void
    {
        [$customer, $site] = $this->customerWithSite();
        config(['services.voice_ai.ticket_type' => 'Preventivo', 'services.voice_ai.intervention_mode' => 'Telefonico']);
        $this->fakeZammad();

        $this->withToken('voice-token')->postJson(route('api.voice.tickets'), $this->ticketPayload($customer, $site))
            ->assertCreated()
            ->assertJsonPath('warnings', ['ticket_type_option_not_found', 'intervention_mode_option_not_found']);

        Http::assertSent(fn ($request): bool => $request->url() === 'https://zammad.example/api/v1/tickets'
            && $request['zn_tipo_ticket'] === 'Preventivo'
            && $request['zn_modalita_intervento'] === 'Telefonico');
    }

    public function test_ticket_is_still_created_with_warnings_when_zammad_fields_are_not_found(): void
    {
        [$customer, $site] = $this->customerWithSite();
        $this->fakeZammad(withFields: false);

        $this->withToken('voice-token')->postJson(route('api.voice.tickets'), $this->ticketPayload($customer, $site))
            ->assertCreated()
            ->assertJsonPath('warnings', ['owner_not_found', 'ticket_type_field_not_found', 'intervention_mode_field_not_found']);
    }

    public function test_warns_when_the_ticket_does_not_come_out_with_the_organization(): void
    {
        [$customer, $site] = $this->customerWithSite();
        $this->fakeZammad(ticketOrganization: null);

        $this->withToken('voice-token')->postJson(route('api.voice.tickets'), $this->ticketPayload($customer, $site))
            ->assertCreated()
            ->assertJsonPath('warnings', ['organization_not_set']);
    }

    public function test_links_an_organization_that_already_exists_on_zammad_instead_of_creating_it(): void
    {
        [$customer, $site] = $this->customerWithSite();
        $customer->forceFill(['name' => 'DE PROVA S.R.L.'])->save();
        Http::fake([
            'zammad.example/api/v1/organizations?*' => Http::response([
                ['id' => 77, 'name' => 'De Prova S.R.L.'],
                ['id' => 78, 'name' => 'De Prova Smart S.R.L.'],
            ]),
            'zammad.example/api/v1/organizations/77' => Http::response(['id' => 77, 'member_ids' => [9]]),
            'zammad.example/api/v1/organizations*' => Http::response(['error' => 'Name has already been taken'], 422),
            'zammad.example/api/v1/users/9' => Http::response(['id' => 9, 'active' => true]),
            'zammad.example/api/v1/object_manager_attributes' => Http::response([]),
            'zammad.example/api/v1/users/search*' => Http::response([]),
            'zammad.example/api/v1/tickets' => Http::response(['id' => 503, 'number' => '260503', 'organization_id' => 77]),
        ]);

        $this->withToken('voice-token')->postJson(route('api.voice.tickets'), $this->ticketPayload($customer, $site))
            ->assertCreated()
            ->assertJsonPath('ticket_id', 503);

        $this->assertSame(77, $customer->fresh()->zammad_organization_id);
        Http::assertSent(fn ($request): bool => $request->url() === 'https://zammad.example/api/v1/tickets'
            && $request['organization_id'] === 77
            && $request['customer_id'] === 9);
        // L'organizzazione trovata viene solo collegata, mai riscritta.
        Http::assertNotSent(fn ($request): bool => $request->method() === 'PUT');
    }

    public function test_site_must_belong_to_the_customer(): void
    {
        [$customer] = $this->customerWithSite();
        $otherSite = CustomerSite::factory()->create();

        $this->withToken('voice-token')->postJson(route('api.voice.tickets'), $this->ticketPayload($customer, $otherSite))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('customer_site_id');
    }

    public function test_reports_a_gateway_error_when_zammad_does_not_create_the_ticket(): void
    {
        [$customer, $site] = $this->customerWithSite();
        $this->fakeZammad(ticketStatus: 500);

        $this->withToken('voice-token')->postJson(route('api.voice.tickets'), $this->ticketPayload($customer, $site))
            ->assertStatus(502)
            ->assertJsonPath('message', 'zammad_ticket_not_created');
    }

    public function test_finds_an_operator_by_spoken_name(): void
    {
        Http::fake([
            'zammad.example/api/v1/users/search*' => Http::response([
                ['id' => 3, 'firstname' => 'Operatore', 'lastname' => 'Esposito', 'login' => 'operatore', 'email' => 'operatore@example.test', 'active' => true],
            ]),
        ]);

        $this->withToken('voice-token')
            ->postJson(route('api.voice.find-operator'), ['name' => 'Operatore'])
            ->assertOk()
            ->assertJsonPath('status', 'found')
            ->assertJsonPath('operator.id', 3)
            ->assertJsonPath('operator.name', 'Operatore Esposito');
    }

    public function test_reports_no_operator_found(): void
    {
        Http::fake(['zammad.example/api/v1/users/search*' => Http::response([])]);

        $this->withToken('voice-token')
            ->postJson(route('api.voice.find-operator'), ['name' => 'Nessuno'])
            ->assertOk()
            ->assertJsonPath('status', 'none');
    }

    public function test_secretary_opens_a_ticket_with_the_dictated_title_and_owner(): void
    {
        [$customer] = $this->customerWithSite();
        $this->fakeZammad();

        $this->withToken('voice-token')
            ->postJson(route('api.voice.secretary-tickets'), [
                'customer_id' => $customer->id,
                'title' => 'Attivazione nuova linea',
                'owner_name' => 'Operatore',
            ])
            ->assertCreated()
            ->assertJsonPath('ticket_id', 501)
            ->assertJsonPath('warnings', []);

        Http::assertSent(fn ($request): bool => $request->url() === 'https://zammad.example/api/v1/tickets'
            && $request['title'] === 'Attivazione nuova linea'
            && $request['owner_id'] === 3
            && $request['customer_id'] === 9
            && $request['organization_id'] === 42);
    }

    public function test_secretary_ticket_without_a_recognized_owner_is_still_created_unassigned(): void
    {
        [$customer] = $this->customerWithSite();
        $this->fakeZammad();

        $this->withToken('voice-token')
            ->postJson(route('api.voice.secretary-tickets'), [
                'customer_id' => $customer->id,
                'title' => 'Attivazione nuova linea',
                'owner_name' => 'Un Nome Inesistente',
            ])
            ->assertCreated()
            ->assertJsonPath('warnings', ['owner_not_found']);

        Http::assertSent(fn ($request): bool => $request->url() === 'https://zammad.example/api/v1/tickets'
            && ! array_key_exists('owner_id', $request->data()));
    }

    public function test_secretary_ticket_without_an_owner_name_is_created_unassigned_and_with_no_warning(): void
    {
        [$customer] = $this->customerWithSite();
        $this->fakeZammad();

        $this->withToken('voice-token')
            ->postJson(route('api.voice.secretary-tickets'), [
                'customer_id' => $customer->id,
                'title' => 'Attivazione nuova linea',
            ])
            ->assertCreated()
            ->assertJsonPath('warnings', []);
    }

    public function test_secretary_ticket_puts_the_dictated_description_in_the_body(): void
    {
        [$customer] = $this->customerWithSite();
        $this->fakeZammad();

        $this->withToken('voice-token')
            ->postJson(route('api.voice.secretary-tickets'), [
                'customer_id' => $customer->id,
                'title' => 'Attivazione nuova linea',
                'description' => 'Il cliente vuole la fibra nella sede nuova entro fine mese',
            ])
            ->assertCreated()
            ->assertJsonPath('warnings', []);

        Http::assertSent(fn ($request): bool => $request->url() === 'https://zammad.example/api/v1/tickets'
            && ! array_key_exists('owner_id', $request->data())
            && str_contains($request['article']['body'], 'Il cliente vuole la fibra nella sede nuova entro fine mese'));
    }

    public function test_secretary_remote_mode_sets_the_choice_as_a_list_and_leaves_the_ticket_open(): void
    {
        [$customer] = $this->customerWithSite();
        $this->fakeZammad();

        $this->withToken('voice-token')
            ->postJson(route('api.voice.secretary-tickets'), [
                'customer_id' => $customer->id,
                'title' => 'Attivazione nuova linea',
                'intervention_mode' => 'remoto',
            ])
            ->assertCreated()
            ->assertJsonPath('warnings', []);

        Http::assertSent(fn ($request): bool => $request->url() === 'https://zammad.example/api/v1/tickets'
            && $request['zn_modalita_intervento'] === ['remoto']
            && $request['state'] === 'open');
    }

    public function test_secretary_on_site_mode_puts_the_ticket_in_progress(): void
    {
        [$customer] = $this->customerWithSite();
        $this->fakeZammad();

        $this->withToken('voice-token')
            ->postJson(route('api.voice.secretary-tickets'), [
                'customer_id' => $customer->id,
                'title' => 'Attivazione nuova linea',
                'intervention_mode' => 'in_sede',
            ])
            ->assertCreated()
            ->assertJsonPath('warnings', []);

        Http::assertSent(fn ($request): bool => $request->url() === 'https://zammad.example/api/v1/tickets'
            && $request['zn_modalita_intervento'] === ['in_sede']
            && $request['state'] === 'In lavorazione');
    }

    public function test_secretary_ticket_without_a_mode_keeps_the_default_state_and_no_mode_field(): void
    {
        [$customer] = $this->customerWithSite();
        $this->fakeZammad();

        $this->withToken('voice-token')
            ->postJson(route('api.voice.secretary-tickets'), [
                'customer_id' => $customer->id,
                'title' => 'Attivazione nuova linea',
            ])
            ->assertCreated();

        Http::assertSent(fn ($request): bool => $request->url() === 'https://zammad.example/api/v1/tickets'
            && $request['state'] === 'open'
            && ! array_key_exists('zn_modalita_intervento', $request->data()));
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
        $customer = Customer::factory()->create(['name' => '2B Forniture s.r.l.', 'email' => 'cliente@example.test']);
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

    /**
     * Zammad finto: l'organizzazione 42 ha già i suoi contatti, il proprietario
     * "Operatore" e i campi personalizzati esistono.
     *
     * @param  list<int>  $members  contatti dell'organizzazione 42
     * @param  array<int, array<string, mixed>>|null  $users  contatti per id (default: attivi)
     */
    private function fakeZammad(
        array $members = [9],
        ?array $users = null,
        bool $withFields = true,
        ?int $ticketOrganization = 42,
        int $ticketStatus = 201,
    ): void {
        $fakes = [
            'zammad.example/api/v1/organizations/42' => Http::response(['id' => 42, 'member_ids' => $members]),
            'zammad.example/api/v1/organizations*' => Http::response(['id' => 42]),
        ];

        foreach ($users ?? array_fill_keys($members, null) as $id => $user) {
            $fakes["zammad.example/api/v1/users/{$id}"] = Http::response($user ?? ['id' => $id, 'active' => true]);
        }

        // Le opzioni hanno CHIAVI diverse dalle etichette, come su Zammad vero:
        // "Tipo ticket" come mappa chiave => etichetta, "Modalità intervento"
        // come elenco di {value, name}.
        $fakes['zammad.example/api/v1/object_manager_attributes'] = Http::response($withFields ? [
            ['object' => 'Ticket', 'name' => 'zn_tipo_ticket', 'display' => 'Tipo ticket', 'data_option' => ['options' => [
                'tipo_informatica' => 'Informatica',
                'tipo_internet' => 'Internet',
                'tipo_voip' => 'VOIP',
            ]]],
            ['object' => 'Ticket', 'name' => 'zn_modalita_intervento', 'display' => 'Modalità intervento', 'data_option' => ['options' => [
                ['value' => 'in_sede', 'name' => 'In sede'],
                ['value' => 'remoto', 'name' => 'Remoto'],
            ]]],
            ['object' => 'Ticket', 'name' => 'zn_tempo_presa_in_carico', 'display' => 'Tempo presa in carico'],
            ['object' => 'Organization', 'name' => 'zn_danea_code', 'display' => 'Codice Danea'],
        ] : []);
        $fakes['zammad.example/api/v1/users/search*'] = Http::response($withFields ? [
            ['id' => 3, 'firstname' => 'Operatore', 'lastname' => 'Esposito', 'login' => 'operatore', 'email' => 'operatore@example.test', 'active' => true],
        ] : []);
        $fakes['zammad.example/api/v1/tickets'] = $ticketStatus >= 400
            ? Http::response(['error' => 'boom'], $ticketStatus)
            : Http::response(['id' => 501, 'number' => '260501', 'organization_id' => $ticketOrganization], $ticketStatus);

        Http::fake($fakes);
    }
}
