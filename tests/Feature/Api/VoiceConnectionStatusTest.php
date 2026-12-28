<?php

namespace Tests\Feature\Api;

use App\Models\CustomerSite;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class VoiceConnectionStatusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.voice_ai.token' => 'voice-token',
            'freeradius.enabled' => true,
            'freeradius.timezone' => 'UTC',
            'freeradius.stale_after_minutes' => 120,
            // FreeRADIUS finto: un database sqlite in memoria con la tabella radacct.
            'database.connections.freeradius' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        ]);
        DB::purge('freeradius');

        Schema::connection('freeradius')->create('radacct', function (Blueprint $table): void {
            $table->id('radacctid');
            $table->string('username');
            $table->dateTime('acctstarttime')->nullable();
            $table->dateTime('acctupdatetime')->nullable();
            $table->dateTime('acctstoptime')->nullable();
            $table->string('acctterminatecause')->nullable();
        });

        Carbon::setTestNow('2026-09-25 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_it_requires_the_bearer_token(): void
    {
        $site = CustomerSite::factory()->create(['radius_username' => 'cliente@zeniith']);

        $this->postJson(route('api.voice.connection-status'), ['customer_site_id' => $site->id])->assertUnauthorized();
    }

    public function test_a_site_that_does_not_exist_is_rejected(): void
    {
        $this->withToken('voice-token')->postJson(route('api.voice.connection-status'), ['customer_site_id' => 999999])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('customer_site_id');
    }

    public function test_an_open_session_means_the_line_is_online_and_says_since_when(): void
    {
        $site = CustomerSite::factory()->create(['radius_username' => 'cliente@zeniith']);
        $this->addSession('cliente@zeniith', start: '2026-09-25 06:45:00', update: '2026-09-25 09:55:00');

        $this->askStatus($site)
            ->assertOk()
            ->assertJsonPath('status', 'online')
            ->assertJsonPath('online_minutes', 195)
            ->assertJsonPath('offline_minutes', null);
    }

    public function test_no_open_session_means_offline_with_the_time_and_the_cause_of_the_last_one(): void
    {
        $site = CustomerSite::factory()->create(['radius_username' => 'cliente@zeniith']);
        $this->addSession('cliente@zeniith', start: '2026-09-24 08:00:00', stop: '2026-09-25 08:25:00', cause: 'Lost-Carrier');
        $this->addSession('cliente@zeniith', start: '2026-09-20 08:00:00', stop: '2026-09-21 09:00:00', cause: 'User-Request');

        $this->askStatus($site)
            ->assertOk()
            ->assertJsonPath('status', 'offline')
            ->assertJsonPath('offline_minutes', 95)
            ->assertJsonPath('terminate_cause', 'Lost-Carrier')
            ->assertJsonPath('online_minutes', null);
    }

    public function test_the_radius_dates_are_read_in_the_radius_server_timezone(): void
    {
        config(['freeradius.timezone' => 'Europe/Rome']);
        $site = CustomerSite::factory()->create(['radius_username' => 'cliente@zeniith']);
        // 10:00 UTC = 12:00 a Roma: una sessione chiusa alle 11:30 (ora di Roma) è di 30 minuti fa.
        $this->addSession('cliente@zeniith', start: '2026-09-25 07:00:00', stop: '2026-09-25 11:30:00', cause: 'Lost-Carrier');

        $this->askStatus($site)->assertJsonPath('offline_minutes', 30);
    }

    public function test_an_open_session_that_stopped_updating_hours_ago_is_not_trusted(): void
    {
        $site = CustomerSite::factory()->create(['radius_username' => 'cliente@zeniith']);
        // Aggiornata l'ultima volta 5 ore fa: residuo di un riavvio del NAS.
        $this->addSession('cliente@zeniith', start: '2026-09-24 20:00:00', update: '2026-09-25 05:00:00');

        $this->askStatus($site)->assertOk()->assertJsonPath('status', 'unknown');
    }

    public function test_an_open_session_without_interim_updates_is_still_online(): void
    {
        $site = CustomerSite::factory()->create(['radius_username' => 'cliente@zeniith']);
        $this->addSession('cliente@zeniith', start: '2026-09-25 09:00:00');

        $this->askStatus($site)->assertJsonPath('status', 'online')->assertJsonPath('online_minutes', 60);
    }

    public function test_it_says_unknown_when_it_cannot_tell(): void
    {
        $withoutUsername = CustomerSite::factory()->create(['radius_username' => null]);
        $neverSeen = CustomerSite::factory()->create(['radius_username' => 'mai-visto@zeniith']);
        $this->askStatus($withoutUsername)->assertJsonPath('status', 'unknown');
        $this->askStatus($neverSeen)->assertJsonPath('status', 'unknown');

        // Integrazione spenta.
        config(['freeradius.enabled' => false]);
        $site = CustomerSite::factory()->create(['radius_username' => 'cliente@zeniith']);
        $this->addSession('cliente@zeniith', start: '2026-09-25 09:00:00');
        $this->askStatus($site)->assertJsonPath('status', 'unknown');
    }

    public function test_another_customers_sessions_are_not_mixed_up(): void
    {
        $site = CustomerSite::factory()->create(['radius_username' => 'cliente@zeniith']);
        $this->addSession('altro@zeniith', start: '2026-09-25 09:00:00');

        $this->askStatus($site)->assertJsonPath('status', 'unknown');
    }

    private function askStatus(CustomerSite $site)
    {
        return $this->withToken('voice-token')->postJson(route('api.voice.connection-status'), ['customer_site_id' => $site->id]);
    }

    private function addSession(string $username, string $start, ?string $update = null, ?string $stop = null, ?string $cause = null): void
    {
        DB::connection('freeradius')->table('radacct')->insert([
            'username' => $username,
            'acctstarttime' => $start,
            'acctupdatetime' => $update,
            'acctstoptime' => $stop,
            'acctterminatecause' => $cause,
        ]);
    }
}
