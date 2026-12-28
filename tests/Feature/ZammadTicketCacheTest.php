<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ZammadTicketCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ZammadTicketCacheTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.zammad.url' => 'https://zammad.example', 'services.zammad.token' => 'secret-token']);
        Cache::flush();
    }

    private function fakeOk(): void
    {
        Http::fake([
            '*/tickets/search*' => Http::response([['id' => 1, 'number' => '1001', 'title' => 'Linea down', 'state_id' => 2, 'priority_id' => 2, 'updated_at' => now()->toIso8601String()]]),
            '*/groups*' => Http::response([]),
            '*/ticket_states*' => Http::response([['id' => 2, 'name' => 'open']]),
            '*/ticket_priorities*' => Http::response([['id' => 2, 'name' => '2 normal']]),
            '*/users*' => Http::response([]),
        ]);
    }

    public function test_a_fresh_copy_is_served_without_calling_zammad_again(): void
    {
        $this->fakeOk();
        $cache = app(ZammadTicketCache::class);

        $cache->tickets();
        $second = $cache->tickets();

        Http::assertSentCount(1);
        $this->assertFalse($second->isStale);
        $this->assertSame('Linea down', $second->data[0]['title']);
    }

    public function test_when_zammad_fails_the_last_good_copy_is_served_as_stale(): void
    {
        $this->fakeOk();
        $cache = app(ZammadTicketCache::class);
        $cache->tickets();

        $this->travel(5)->minutes();
        Http::fake(fn () => throw new ConnectionException('cURL error 60: SSL certificate problem'));
        $result = $cache->tickets();

        $this->assertTrue($result->isAvailable);
        $this->assertTrue($result->isStale);
        $this->assertSame('Linea down', $result->data[0]['title']);
    }

    public function test_without_any_cached_copy_a_failure_is_reported_as_unavailable(): void
    {
        Http::fake(['*' => Http::response('boom', 500)]);

        $result = app(ZammadTicketCache::class)->tickets();

        $this->assertFalse($result->isAvailable);
        $this->assertSame([], $result->data);
    }

    public function test_an_empty_ticket_list_from_a_healthy_zammad_is_cached_as_valid(): void
    {
        Http::fake(['*' => Http::response([])]);

        $result = app(ZammadTicketCache::class)->tickets();

        $this->assertTrue($result->isAvailable);
        $this->assertFalse($result->isStale);
    }

    public function test_the_tickets_page_shows_the_stale_notice_instead_of_failing(): void
    {
        $this->fakeOk();
        $user = User::factory()->create();
        $user->givePermissionTo('tickets.view');
        $this->actingAs($user)->get(route('tickets.index'))->assertOk()->assertSee('Linea down')->assertDontSee('Dati aggiornati al');

        $this->travel(10)->minutes();
        Http::fake(fn () => throw new ConnectionException('timeout'));

        $this->actingAs($user)->get(route('tickets.index'))
            ->assertOk()
            ->assertSee('Linea down')
            ->assertSee('Zammad non risponde: dati aggiornati al');
    }

    public function test_the_tickets_page_does_not_error_without_cache_and_without_zammad(): void
    {
        Http::fake(fn () => throw new ConnectionException('down'));
        $user = User::factory()->create();
        $user->givePermissionTo('tickets.view');

        $this->actingAs($user)->get(route('tickets.index'))->assertOk()->assertSee('Zammad non è raggiungibile');
    }
}
