<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\SystemAlertNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AlertNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_opening_a_notification_marks_it_read_and_redirects_to_its_url(): void
    {
        $user = User::factory()->create(['role' => 'root']);
        $user->notify(new SystemAlertNotification('warning', 'Titolo', 'Messaggio', 'https://example.test/target'));
        $notification = $user->notifications()->first();

        $this->assertNull($notification->read_at);

        $response = $this->actingAs($user)->get(route('notifications.open', $notification->id));

        $response->assertRedirect('https://example.test/target');
        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_read_all_marks_every_unread_notification_as_read(): void
    {
        $user = User::factory()->create(['role' => 'root']);
        $user->notify(new SystemAlertNotification('warning', 'A', 'A', null));
        $user->notify(new SystemAlertNotification('critical', 'B', 'B', null));

        $this->assertSame(2, $user->unreadNotifications()->count());

        $this->actingAs($user)->post(route('notifications.read-all'))->assertRedirect();

        $this->assertSame(0, $user->unreadNotifications()->count());
    }
}
