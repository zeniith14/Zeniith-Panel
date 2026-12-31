<?php

namespace Tests\Feature;

use App\Contracts\NetworkOverview;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HiddenWhenUnavailableTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_map_has_no_network_layers_without_a_network_module(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        $this->app->offsetUnset(NetworkOverview::class);

        $this->actingAs($root)->get(route('map'))
            ->assertOk()
            ->assertSee('data-layer-toggle="customers"', false)
            ->assertDontSee('data-layer-toggle="bras"', false)
            ->assertDontSee('data-layer-toggle="pops"', false);
    }

    public function test_upload_button_needs_the_permission_to_upload(): void
    {
        $this->seed(PermissionSeeder::class);
        User::factory()->create(['role' => 'root']);
        $reader = User::factory()->create(['role' => 'user']);
        $reader->givePermissionTo('documents.view');

        $this->actingAs($reader)->get(route('documents.index'))
            ->assertOk()
            ->assertDontSee(route('documents.upload.create'));
    }

    public function test_the_alert_box_disappears_when_there_is_nothing_to_show(): void
    {
        $this->assertSame('', trim((string) $this->blade('<x-system-alert-list :alerts="$alerts" />', ['alerts' => collect()])));
    }
}
