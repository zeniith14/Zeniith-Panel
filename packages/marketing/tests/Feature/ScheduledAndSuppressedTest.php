<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Modules\Marketing\Mail\CampaignMail;
use Modules\Marketing\Models\MarketingCampaign;
use Modules\Marketing\Models\MarketingList;
use Modules\Marketing\Models\MarketingSuppression;
use Tests\TestCase;

class ScheduledAndSuppressedTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_scheduled_campaign_goes_out_at_its_time_and_skips_excluded_addresses(): void
    {
        Mail::fake();
        config(['app.display_timezone' => 'Europe/Rome']);
        $this->travelTo('2026-06-10 07:00 UTC');
        $admin = User::factory()->create(['role' => 'root']);
        $list = MarketingList::query()->create(['name' => 'Novità']);
        foreach (['si@esempio.test' => 't1', 'no@esempio.test' => 't2'] as $email => $token) {
            $list->subscribers()->create(['email' => $email, 'status' => 'subscribed', 'unsubscribe_token' => $token]);
        }
        MarketingSuppression::add('NO@esempio.test');

        $this->actingAs($admin)->post(route('marketing.campaigns.store'), [
            'list_id' => $list->id, 'name' => 'Estate', 'subject' => 'Ciao', 'body' => 'Testo', 'scheduled_at' => '2026-06-10T10:00',
        ])->assertRedirect();
        $campaign = MarketingCampaign::query()->sole();
        $this->assertSame('scheduled', $campaign->status);

        // In Italia sono le 9: ancora presto
        $this->artisan('marketing:send-scheduled')->assertSuccessful();
        Mail::assertNothingSent();

        $this->travelTo('2026-06-10 08:05 UTC');
        $this->artisan('marketing:send-scheduled')->assertSuccessful();
        $this->artisan('marketing:send-scheduled')->assertSuccessful();

        Mail::assertSent(CampaignMail::class, 1);
        Mail::assertSent(CampaignMail::class, fn (CampaignMail $mail): bool => $mail->hasTo('si@esempio.test'));
        $this->assertSame('sent', $campaign->fresh()->status);
    }

    public function test_scheduling_needs_the_send_permission_and_the_recipient_can_leave_everything(): void
    {
        $writer = User::factory()->create();
        $writer->givePermissionTo('marketing.view', 'marketing.create');
        $list = MarketingList::query()->create(['name' => 'Novità']);
        $list->subscribers()->create(['email' => 'via@esempio.test', 'status' => 'subscribed', 'unsubscribe_token' => 'abc123']);

        $this->actingAs($writer)->post(route('marketing.campaigns.store'), [
            'list_id' => $list->id, 'name' => 'X', 'subject' => 'Y', 'body' => 'Z', 'scheduled_at' => '2026-06-10T10:00',
        ])->assertSessionHasErrors('scheduled_at');
        $this->assertSame(0, MarketingCampaign::query()->count());

        auth()->logout();
        $this->post(route('marketing.public.unsubscribe.confirm', 'abc123'), ['everything' => '1'])->assertRedirect();
        $this->assertDatabaseHas('marketing_suppressions', ['email' => 'via@esempio.test']);
    }
}
