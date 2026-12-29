<?php

namespace Tests\Feature;

use App\Events\CallRecorded;
use App\Models\CustomerSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Modules\VoipUcm\Models\UcmExtension;
use Modules\VoipUcm\Services\UcmApiService;
use Tests\TestCase;

class UcmApiServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): UcmApiService
    {
        return app(UcmApiService::class);
    }

    public function test_returns_nothing_and_calls_no_http_when_the_site_has_no_ucm_configured(): void
    {
        $site = CustomerSite::factory()->create(['ucm_url' => null, 'ucm_username' => null]);

        $this->assertSame([], $this->service()->callStatsForGroup($site, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30')));
        Http::assertNothingSent();
    }

    public function test_returns_nothing_when_no_extension_is_mapped_for_the_site(): void
    {
        $site = CustomerSite::factory()->create([
            'ucm_url' => '192.0.2.23', 'ucm_port' => 8080, 'ucm_username' => 'api', 'ucm_password' => 'secret',
        ]);

        $this->assertSame([], $this->service()->callStatsForGroup($site, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30')));
        Http::assertNothingSent();
    }

    public function test_computes_incoming_outgoing_and_missed_calls_per_mapped_extension(): void
    {
        $site = CustomerSite::factory()->create([
            'ucm_url' => '192.0.2.23', 'ucm_port' => 8080, 'ucm_username' => 'api', 'ucm_password' => 'secret',
        ]);
        UcmExtension::query()->create(['customer_site_id' => $site->id, 'extension' => '201', 'employee_name' => 'Mario Rossi']);
        UcmExtension::query()->create(['customer_site_id' => $site->id, 'extension' => '202', 'employee_name' => 'Luca Bianchi']);

        Http::fake(fn () => Http::response([
            'cdr' => [
                // 201 chiama fuori, risposta - outgoing per 201.
                ['caller' => '201', 'callee' => '0817654321', 'duration' => 120, 'billsec' => 110, 'disposition' => 'ANSWERED'],
                // Chiamata esterna per 202, risposta - incoming per 202.
                ['caller' => '0912345678', 'callee' => '202', 'duration' => 45, 'billsec' => 40, 'disposition' => 'ANSWERED'],
                // Chiamata esterna per 202, NON risposta - persa, 25s di squillo.
                ['caller' => '0933333333', 'callee' => '202', 'duration' => 25, 'billsec' => 0, 'disposition' => 'NO ANSWER'],
                // Chiamata interna tra estensioni mappate - conta su entrambi i lati.
                ['caller' => '201', 'callee' => '202', 'duration' => 30, 'billsec' => 20, 'disposition' => 'ANSWERED'],
            ],
        ]));

        $stats = $this->service()->callStatsForGroup($site, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30'));

        $this->assertSame('Mario Rossi', $stats['201']['employee_name']);
        $this->assertSame(2, $stats['201']['outgoing']); // esterna + interna verso 202
        $this->assertSame(0, $stats['201']['incoming']);

        $this->assertSame('Luca Bianchi', $stats['202']['employee_name']);
        $this->assertSame(2, $stats['202']['incoming']); // esterna + interna da 201
        $this->assertSame(1, $stats['202']['missed']);
        $this->assertSame(25, $stats['202']['missed_ring_seconds']);
    }

    public function test_announces_only_calls_with_the_outside_world(): void
    {
        Event::fake([CallRecorded::class]);
        $site = CustomerSite::factory()->create([
            'ucm_url' => '192.0.2.23', 'ucm_port' => 8080, 'ucm_username' => 'api', 'ucm_password' => 'secret',
        ]);
        Http::fake(fn () => Http::response(['cdr' => [
            ['uniqueid' => '1', 'src' => '0912345678', 'dst' => '202', 'start' => '2026-09-10 10:00:00', 'billsec' => 40],
            ['uniqueid' => '2', 'src' => '201', 'dst' => '202', 'start' => '2026-09-10 11:00:00', 'billsec' => 5],
        ]]));

        $this->assertSame(1, $this->service()->announceCalls($site, Carbon::parse('2026-09-10'), Carbon::parse('2026-09-11')));

        Event::assertDispatched(CallRecorded::class, fn (CallRecorded $call): bool => $call->incoming
            && $call->phone === '0912345678' && $call->startedAt->format('H:i') === '08:00');
    }

    public function test_pages_through_more_than_a_thousand_records(): void
    {
        $site = CustomerSite::factory()->create([
            'ucm_url' => '192.0.2.23', 'ucm_port' => 8080, 'ucm_username' => 'api', 'ucm_password' => 'secret',
        ]);
        UcmExtension::query()->create(['customer_site_id' => $site->id, 'extension' => '201', 'employee_name' => 'Mario Rossi']);

        $fullPage = array_fill(0, 1000, ['caller' => '201', 'callee' => '0817654321', 'duration' => 10, 'billsec' => 10, 'disposition' => 'ANSWERED']);
        $lastPage = array_fill(0, 3, ['caller' => '201', 'callee' => '0817654321', 'duration' => 10, 'billsec' => 10, 'disposition' => 'ANSWERED']);

        Http::fake(fn ($request) => str_contains($request->url(), 'offset=1000')
            ? Http::response(['cdr' => $lastPage])
            : Http::response(['cdr' => $fullPage]));

        $stats = $this->service()->callStatsForGroup($site, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30'));

        $this->assertSame(1003, $stats['201']['outgoing']);
        Http::assertSentCount(2);
    }

    public function test_lists_the_extensions_configured_on_the_ucm_via_the_challenge_login_flow(): void
    {
        $site = CustomerSite::factory()->create([
            'ucm_url' => '192.0.2.23', 'ucm_api_port' => 8089, 'ucm_username' => 'api', 'ucm_password' => 'secret',
        ]);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"challenge"') => Http::response(['response' => ['challenge' => '0000001652831717'], 'status' => 0]),
            str_contains($request->body(), '"login"') => Http::response(['response' => ['cookie' => 'sid877877-1574437822'], 'status' => 0]),
            str_contains($request->body(), '"listAccount"') => Http::response([
                'response' => [
                    'account' => [
                        ['extension' => '201', 'fullname' => 'Mario Rossi', 'status' => 'Idle', 'addr' => '192.168.16.50:5060'],
                        ['extension' => '202', 'fullname' => 'Luca Bianchi', 'status' => 'Unavailable', 'addr' => '-'],
                    ],
                    'page' => 1, 'total_item' => 2, 'total_page' => 1,
                ],
                'status' => 0,
            ]),
            default => Http::response(['status' => -1], 500),
        });

        $extensions = $this->service()->listExtensions($site);

        $this->assertCount(2, $extensions);
        $this->assertSame('201', $extensions[0]['extension']);
        $this->assertSame('Mario Rossi', $extensions[0]['fullname']);
        $this->assertSame('192.168.16.50:5060', $extensions[0]['addr']);

        Http::assertSent(fn ($request): bool => str_contains($request->url(), '192.0.2.23:8089/api'));
    }

    public function test_list_extensions_returns_nothing_when_the_site_has_no_ucm_configured(): void
    {
        $site = CustomerSite::factory()->create(['ucm_url' => null, 'ucm_username' => null]);

        $this->assertSame([], $this->service()->listExtensions($site));
        Http::assertNothingSent();
    }

    public function test_list_extensions_returns_nothing_when_the_challenge_step_fails(): void
    {
        $site = CustomerSite::factory()->create([
            'ucm_url' => '192.0.2.23', 'ucm_username' => 'api', 'ucm_password' => 'secret',
        ]);

        Http::fake(fn () => Http::response(['status' => -1], 401));

        $this->assertSame([], $this->service()->listExtensions($site));
    }

    public function test_returns_nothing_when_the_ucm_is_unreachable(): void
    {
        $site = CustomerSite::factory()->create([
            'ucm_url' => '192.0.2.23', 'ucm_port' => 8080, 'ucm_username' => 'api', 'ucm_password' => 'secret',
        ]);
        UcmExtension::query()->create(['customer_site_id' => $site->id, 'extension' => '201', 'employee_name' => 'Mario Rossi']);

        Http::fake(fn () => throw new ConnectionException('timeout'));

        $this->assertSame([], $this->service()->callStatsForGroup($site, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30')));
    }
}
