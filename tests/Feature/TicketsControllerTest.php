<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TicketsControllerTest extends TestCase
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

    public function test_user_without_permission_cannot_view_tickets(): void
    {
        $this->actingAs(User::factory()->create())->get(route('tickets.index'))->assertForbidden();
    }

    public function test_ticket_list_is_loaded_from_zammad_and_linked_to_the_customer(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('tickets.view');
        $customer = Customer::factory()->create(['name' => 'Cliente Uno']);
        $customer->forceFill(['zammad_organization_id' => 42])->saveQuietly();
        $this->fakeZammad([
            'tickets' => [[
                'id' => 7, 'number' => '260007', 'title' => 'Internet non disponibile',
                'organization_id' => 42, 'state_id' => 2, 'priority_id' => 3,
                'updated_at' => now()->toIso8601String(),
            ]],
        ]);

        $this->actingAs($user)->get(route('tickets.index'))
            ->assertOk()
            ->assertSee('Internet non disponibile')
            ->assertSee('Cliente Uno')
            ->assertSee('Aperto')
            ->assertSee('3 alta');
    }

    public function test_ticket_list_shows_group_owner_and_a_clickable_row(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('tickets.view');
        $this->fakeZammad([
            'tickets' => [[
                'id' => 7, 'number' => '260007', 'title' => 'Linea assente',
                'state_id' => 2, 'priority_id' => 3, 'group_id' => 1, 'owner_id' => 2,
                'updated_at' => now()->toIso8601String(),
            ]],
        ]);

        $this->actingAs($user)->get(route('tickets.index'))
            ->assertOk()
            ->assertSee('Assegnato a')
            ->assertSee('Gruppo')
            ->assertSee("window.location.href = '".route('tickets.show', 7)."'", false);
    }

    public function test_ticket_page_offers_separate_reply_and_internal_note_tabs(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('tickets.view', 'tickets.reply');
        $this->fakeZammad([
            'ticket' => ['id' => 7, 'number' => '260007', 'title' => 'Linea assente', 'state_id' => 2, 'priority_id' => 3, 'group_id' => 1, 'owner_id' => 2, 'customer_id' => 9],
            'articles' => [],
        ]);

        $this->actingAs($user)->get(route('tickets.show', 7))
            ->assertOk()
            ->assertSee('Rispondi al cliente')
            ->assertSee('Salva nota')
            ->assertSee('Cliente non collegato');
    }

    public function test_authorized_user_can_open_a_ticket_for_a_customer(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('tickets.create');
        $customer = Customer::factory()->create(['email' => 'cliente@example.test']);
        $this->fakeZammad(['organization' => ['id' => 42], 'created_ticket' => ['id' => 77]]);

        $response = $this->actingAs($user)->post(route('tickets.store'), [
            'customer_id' => $customer->id,
            'title' => 'Linea assente',
            'body' => 'Il cliente non naviga.',
            'group' => 'Supporto',
            'priority' => '3 alta',
        ]);

        $response->assertRedirect(route('tickets.show', 77));
        Http::assertSent(fn ($request): bool => $request->url() === 'https://zammad.example/api/v1/tickets'
            && $request->method() === 'POST'
            && $request['customer_id'] === 'guess:cliente@example.test'
            && $request['article']['sender'] === 'Customer'
            && $request['article']['body'] === 'Il cliente non naviga.');
    }

    /**
     * Un cliente del gestionale è facoltativo: un ticket può riguardare
     * anche chi non è ancora un cliente registrato, con solo un'email
     * scritta a mano - "guess:" funziona comunque, e organization_id
     * semplicemente non viene mandato.
     */
    public function test_a_ticket_can_be_opened_without_a_registered_customer_using_just_an_email(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('tickets.create');
        $this->fakeZammad(['created_ticket' => ['id' => 78]]);

        $response = $this->actingAs($user)->post(route('tickets.store'), [
            'customer_email' => 'prospect@example.test',
            'title' => 'Richiesta preventivo',
            'body' => 'Vorrei un preventivo.',
            'group' => 'Supporto',
            'priority' => '3 alta',
        ]);

        $response->assertRedirect(route('tickets.show', 78));
        Http::assertSent(fn ($request): bool => $request->url() === 'https://zammad.example/api/v1/tickets'
            && $request['customer_id'] === 'guess:prospect@example.test'
            && ! array_key_exists('organization_id', $request->data()));
    }

    public function test_opening_a_ticket_requires_either_a_customer_or_an_email(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('tickets.create');

        $response = $this->actingAs($user)->post(route('tickets.store'), [
            'title' => 'Richiesta senza contatto',
            'body' => 'Corpo del ticket.',
            'group' => 'Supporto',
            'priority' => '3 alta',
        ]);

        $response->assertSessionHasErrors(['customer_id', 'customer_email']);
    }

    public function test_authorized_user_can_view_and_reply_to_a_ticket(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('tickets.view', 'tickets.reply');
        $this->fakeZammad([
            'ticket' => ['id' => 7, 'number' => '260007', 'title' => 'Linea assente', 'state_id' => 2, 'priority_id' => 3, 'group_id' => 1, 'owner_id' => 2, 'customer_id' => 9],
            'articles' => [['id' => 1, 'body' => 'Richiesta iniziale', 'created_at' => now()->toIso8601String()]],
            'created_article' => ['id' => 2],
        ]);

        $this->actingAs($user)->get(route('tickets.show', 7))
            ->assertOk()
            ->assertSee('Linea assente')
            ->assertSee('Richiesta iniziale');

        $this->actingAs($user)->post(route('tickets.articles.store', 7), [
            'body' => 'Verifica eseguita.',
            'internal' => '1',
            'time_unit' => 15,
        ])->assertRedirect();

        Http::assertSent(fn ($request): bool => $request->url() === 'https://zammad.example/api/v1/ticket_articles'
            && $request['ticket_id'] === 7
            && $request['internal'] === true
            && $request['time_unit'] === '15');
    }

    public function test_authorized_user_can_update_ticket_workflow_fields(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('tickets.update');
        $this->fakeZammad(['updated_ticket' => ['id' => 7]]);

        $this->actingAs($user)->put(route('tickets.update', 7), [
            'state' => 'closed',
            'priority' => '2 normal',
            'group' => 'Supporto',
            'owner_id' => 4,
        ])->assertRedirect();

        Http::assertSent(fn ($request): bool => $request->url() === 'https://zammad.example/api/v1/tickets/7'
            && $request->method() === 'PUT'
            && $request['state'] === 'closed'
            && $request['owner_id'] === 4);
    }

    public function test_public_reply_is_sent_as_an_email_to_the_ticket_customer(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('tickets.reply');
        $this->fakeZammad([
            'ticket' => ['id' => 7, 'title' => 'Linea assente', 'customer_id' => 9],
            'created_article' => ['id' => 2],
        ]);

        $this->actingAs($user)->post(route('tickets.articles.store', 7), [
            'body' => 'Il collegamento è stato ripristinato.',
        ])->assertRedirect();

        Http::assertSent(fn ($request): bool => $request->url() === 'https://zammad.example/api/v1/ticket_articles'
            && $request['type'] === 'email'
            && $request['to'] === 'cliente@example.test'
            && $request['internal'] === false);
    }

    /** @param array<string, mixed> $responses */
    private function fakeZammad(array $responses): void
    {
        Http::fake(function ($request) use ($responses) {
            $path = parse_url($request->url(), PHP_URL_PATH);

            return match (true) {
                $path === '/api/v1/tickets/search' && $request->method() === 'GET' => Http::response($responses['tickets'] ?? []),
                $path === '/api/v1/tickets' && $request->method() === 'POST' => Http::response($responses['created_ticket'] ?? [], 201),
                $path === '/api/v1/tickets/7' && $request->method() === 'GET' => Http::response($responses['ticket'] ?? []),
                $path === '/api/v1/tickets/7' && $request->method() === 'PUT' => Http::response($responses['updated_ticket'] ?? []),
                $path === '/api/v1/ticket_articles/by_ticket/7' => Http::response($responses['articles'] ?? []),
                $path === '/api/v1/ticket_articles' => Http::response($responses['created_article'] ?? [], 201),
                $path === '/api/v1/organizations' => Http::response($responses['organization'] ?? [], 201),
                $path === '/api/v1/groups' => Http::response([['id' => 1, 'name' => 'Supporto']]),
                $path === '/api/v1/ticket_states' => Http::response([['id' => 2, 'name' => 'aperto']]),
                $path === '/api/v1/ticket_priorities' => Http::response([['id' => 3, 'name' => '3 alta']]),
                $path === '/api/v1/users' => Http::response([['id' => 2, 'firstname' => 'Mario', 'lastname' => 'Rossi']]),
                $path === '/api/v1/users/9' => Http::response(['id' => 9, 'email' => 'cliente@example.test']),
                default => Http::response([], 404),
            };
        });
    }
}
