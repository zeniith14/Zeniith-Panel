<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Modules\Marketing\Mail\AutomationMail;
use Modules\Marketing\Models\MarketingAutomation;
use Modules\Marketing\Models\MarketingList;
use Modules\Marketing\Models\MarketingSubscriber;
use Tests\TestCase;

class AutomationTest extends TestCase
{
    use RefreshDatabase;

    public function test_steps_reach_only_new_subscribers_once_and_after_their_delay(): void
    {
        Mail::fake();
        $user = User::factory()->create(['role' => 'root']);
        $list = MarketingList::query()->create(['name' => 'Novità di prova']);
        $join = fn (string $email, string $status = 'subscribed') => MarketingSubscriber::query()->create(['list_id' => $list->id, 'email' => $email, 'status' => $status, 'unsubscribe_token' => Str::random(48)]);
        $this->travelTo('2026-06-01 10:00 UTC');
        $join('vecchio@example.test');

        $this->travelTo('2026-06-02 10:00 UTC');
        $this->actingAs($user)->post(route('marketing.automations.store'), ['name' => 'Benvenuto', 'list_id' => $list->id])->assertSessionHasNoErrors();
        $automation = MarketingAutomation::query()->sole();
        $this->post(route('marketing.automations.toggle', $automation->id))->assertSessionHasErrors('name');
        $this->post(route('marketing.automations.steps.store', $automation->id), ['delay_days' => 2, 'subject' => 'Ciao', 'body' => 'Ciao {nome}']);
        $this->post(route('marketing.automations.toggle', $automation->id))->assertSessionHasNoErrors();
        $this->travelTo('2026-06-03 10:00 UTC');
        $join('nuovo@example.test');
        $join('uscito@example.test', 'unsubscribed');

        $this->artisan('marketing:automate')->assertSuccessful();
        Mail::assertNothingSent();
        $this->travelTo('2026-06-06 10:00 UTC');
        $this->artisan('marketing:automate')->assertSuccessful();
        $this->artisan('marketing:automate')->assertSuccessful();
        Mail::assertSent(AutomationMail::class, 1);
        Mail::assertSent(AutomationMail::class, fn (AutomationMail $mail) => $mail->hasTo('nuovo@example.test'));
        $this->get(route('marketing.automations.index'))->assertOk()->assertSee('Benvenuto');
    }
}
