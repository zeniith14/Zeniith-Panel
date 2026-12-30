<?php

namespace Tests\Feature\Admin;

use App\Models\Team;
use App\Models\User;
use App\Support\Visibility\RecordVisibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class TeamsTest extends TestCase
{
    use RefreshDatabase;

    public function test_root_creates_updates_and_deletes_a_team(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        [$leader, $member] = User::factory()->count(2)->create();
        $this->actingAs($root);

        $this->post(route('admin.teams.store'), ['name' => 'Commerciale', 'leader_id' => $leader->id, 'members' => [$member->id]])
            ->assertRedirect(route('admin.teams.index'));
        $team = Team::query()->sole();
        $this->assertSame([$member->id], $team->members->modelKeys());

        $this->get(route('admin.teams.index'))->assertOk()->assertSee('Commerciale');

        $this->put(route('admin.teams.update', $team), ['name' => 'Vendite'])->assertSessionHasNoErrors();
        $this->assertSame([], $team->fresh()->members->modelKeys());

        $this->delete(route('admin.teams.destroy', $team))->assertRedirect();
        $this->assertDatabaseCount('teams', 0);
    }

    public function test_only_root_manages_teams_and_names_are_unique(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        Team::factory()->create(['name' => 'Commerciale']);

        $this->actingAs(User::factory()->create())->get(route('admin.teams.index'))->assertForbidden();
        $this->actingAs($root)->post(route('admin.teams.store'), ['name' => 'Commerciale'])->assertSessionHasErrors('name');
    }

    public function test_visibility_goes_from_own_to_team_to_all(): void
    {
        User::factory()->create(['role' => 'root']);
        [$me, $teammate, $leader, $stranger] = User::factory()->count(4)->create();
        Team::factory()->create(['leader_id' => $leader->id])->members()->attach([$me->id, $teammate->id]);
        foreach (['view', 'view_team', 'view_all'] as $action) {
            Permission::findOrCreate("leads.{$action}", 'web');
        }
        $visibility = app(RecordVisibility::class);

        $me->givePermissionTo('leads.view');
        $this->assertSame([$me->id], $visibility->userIds($me, 'leads'));
        $this->assertFalse($visibility->allows($me, 'leads', null));

        $me->givePermissionTo('leads.view_team');
        $this->assertEqualsCanonicalizing([$me->id, $teammate->id, $leader->id], $visibility->userIds($me, 'leads'));
        $this->assertTrue($visibility->allows($me, 'leads', null));
        $this->assertFalse($visibility->allows($me, 'leads', $stranger->id));

        $me->givePermissionTo('leads.view_all');
        $this->assertNull($visibility->userIds($me, 'leads'));
        $this->assertTrue($visibility->allows($me, 'leads', $stranger->id));
    }
}
