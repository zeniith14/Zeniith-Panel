<?php

namespace Tests\Feature;

use App\Jobs\SyncZabbixAlertsJob;
use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\SystemAlert;
use App\Services\ZabbixApiService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SyncZabbixAlertsJobTest extends TestCase
{
    use RefreshDatabase;

    private function zabbixSite(string $url = 'https://zabbix.example/api_jsonrpc.php'): CustomerSite
    {
        Queue::fake();
        Cache::flush();

        return CustomerSite::factory()->for(Customer::factory()->create())->create([
            'zabbix_url' => $url, 'zabbix_auth_token' => 'tok', 'zabbix_host_group' => 'Clienti/Acme',
        ]);
    }

    /** @param list<array<string, mixed>> $problems */
    private function fakeZabbix(array $problems, string $host = 'zabbix.example'): void
    {
        Http::swap(new HttpFactory); // sostituisce i finti precedenti: in Laravel vince il primo registrato
        Http::fake([
            "{$host}/*" => fn ($request) => Http::response(['result' => $request['method'] === 'hostgroup.get' ? [['groupid' => '7', 'name' => 'Clienti/Acme']] : $problems]),
        ]);
    }

    public function test_problems_become_alerts_with_mapped_severity(): void
    {
        $site = $this->zabbixSite();
        $this->fakeZabbix([
            ['eventid' => '101', 'name' => 'Link down', 'clock' => (string) now()->subMinutes(5)->timestamp, 'severity' => '5'],
            ['eventid' => '102', 'name' => 'CPU alta', 'clock' => (string) now()->timestamp, 'severity' => '2'],
        ]);

        (new SyncZabbixAlertsJob)->handle(app(ZabbixApiService::class));

        $this->assertSame('critical', SystemAlert::query()->where('title', 'Link down')->value('severity'));
        $this->assertSame('warning', SystemAlert::query()->where('title', 'CPU alta')->value('severity'));
        $this->assertSame($site->customer_id, SystemAlert::query()->where('title', 'Link down')->value('customer_id'));
    }

    public function test_it_is_idempotent_and_resolves_problems_that_disappeared(): void
    {
        $this->zabbixSite();
        $problem = ['eventid' => '101', 'name' => 'Link down', 'clock' => (string) now()->timestamp, 'severity' => '4'];
        $this->fakeZabbix([$problem, ['eventid' => '102', 'name' => 'Disco pieno', 'clock' => (string) now()->timestamp, 'severity' => '3']]);
        $job = new SyncZabbixAlertsJob;

        $job->handle(app(ZabbixApiService::class));
        $job->handle(app(ZabbixApiService::class));
        $this->assertSame(2, SystemAlert::query()->count());

        $this->fakeZabbix([$problem]);
        $job->handle(app(ZabbixApiService::class));

        $this->assertSame('open', SystemAlert::query()->where('title', 'Link down')->value('status'));
        $resolved = SystemAlert::query()->where('title', 'Disco pieno')->firstOrFail();
        $this->assertSame('resolved', $resolved->status);
        $this->assertNotNull($resolved->resolved_at);
    }

    public function test_an_unreachable_zabbix_never_resolves_existing_alerts(): void
    {
        $this->zabbixSite();
        $this->fakeZabbix([['eventid' => '101', 'name' => 'Link down', 'clock' => (string) now()->timestamp, 'severity' => '4']]);
        (new SyncZabbixAlertsJob)->handle(app(ZabbixApiService::class));

        Cache::flush();
        Http::fake(fn () => throw new ConnectionException('timeout'));
        (new SyncZabbixAlertsJob)->handle(app(ZabbixApiService::class));

        $this->assertSame('open', SystemAlert::query()->firstOrFail()->status);
        $this->assertSame(1, Cache::get(SyncZabbixAlertsJob::LAST_SYNC_CACHE_KEY)['failed_sites']);
    }

    public function test_manually_closed_alerts_are_not_reopened_and_sites_are_isolated(): void
    {
        $site = $this->zabbixSite();
        $other = CustomerSite::factory()->create(['zabbix_url' => 'https://other.example/api', 'zabbix_host_group' => 'G']);
        $this->fakeZabbix([['eventid' => '101', 'name' => 'Link down', 'clock' => (string) now()->timestamp, 'severity' => '4']]);
        (new SyncZabbixAlertsJob)->handle(app(ZabbixApiService::class));
        SystemAlert::query()->firstOrFail()->update(['status' => 'resolved']);

        (new SyncZabbixAlertsJob)->handle(app(ZabbixApiService::class));

        $this->assertSame('resolved', SystemAlert::query()->where('source_type', "zabbix:{$site->id}")->firstOrFail()->status);
        $this->assertSame(0, SystemAlert::query()->where('source_type', "zabbix:{$other->id}")->count());
    }

    public function test_the_job_is_scheduled(): void
    {
        $events = collect(app(Schedule::class)->events());

        $this->assertTrue($events->contains(fn ($event) => $event->description === 'sync-zabbix-alerts' && $event->expression === '*/2 * * * *'));
    }
}
