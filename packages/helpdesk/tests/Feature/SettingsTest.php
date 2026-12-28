<?php

namespace Modules\Helpdesk\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Helpdesk\Models\SlaPolicy;
use Modules\Helpdesk\Models\Stage;
use Modules\Helpdesk\Models\Team;
use Modules\Helpdesk\Models\Ticket;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role' => 'root']));
    }

    public function test_the_page_shows_the_default_configuration(): void
    {
        $this->get(route('settings.helpdesk.index'))->assertOk()->assertSee('Assistenza')->assertSee('In attesa del cliente')->assertSee('Guasto');
    }

    public function test_a_team_is_saved_with_its_members_and_hours(): void
    {
        $member = User::factory()->create();

        $this->post(route('settings.helpdesk.teams.store'), [
            'name' => 'Reperibilità', 'assignment_method' => 'balanced', 'working_days' => ['6', '7'],
            'work_start' => '08:00', 'work_end' => '20:00', 'is_active' => '1', 'members' => [$member->id],
        ])->assertSessionHasNoErrors();

        $team = Team::query()->where('name', 'Reperibilità')->sole();
        $this->assertSame([6, 7], $team->working_days);
        $this->assertTrue($team->members->contains($member));
    }

    public function test_a_team_or_stage_with_tickets_cannot_be_deleted(): void
    {
        $team = Team::query()->sole();
        $ticket = Ticket::factory()->create(['team_id' => $team->id]);

        $this->delete(route('settings.helpdesk.teams.destroy', $team))->assertSessionHasErrors('team');
        $this->delete(route('settings.helpdesk.stages.destroy', $ticket->stage_id))->assertSessionHasErrors('stage');
        $this->assertModelExists($team);
    }

    public function test_the_only_resolved_stage_cannot_be_removed_or_repurposed(): void
    {
        $done = Stage::first('done');

        $this->delete(route('settings.helpdesk.stages.destroy', $done))->assertSessionHasErrors('stage');
        $this->put(route('settings.helpdesk.stages.update', $done), ['name' => 'Risolto', 'category' => 'open'])->assertSessionHasErrors('stage');
        $this->put(route('settings.helpdesk.stages.update', $done), ['name' => 'Chiuso', 'category' => 'done'])->assertSessionHasNoErrors();
    }

    public function test_stages_are_reordered(): void
    {
        $this->patch(route('settings.helpdesk.stages.move', Stage::query()->where('name', 'In lavorazione')->sole()), ['direction' => 'up']);

        $this->assertSame(['In lavorazione', 'Nuovo'], Stage::query()->orderBy('position')->limit(2)->pluck('name')->all());
    }

    public function test_sla_times_are_saved_in_hours_and_blank_rows_remove_the_rule(): void
    {
        $times = fn (?string $first, ?string $resolution): array => ['first_response' => $first, 'resolution' => $resolution];

        $this->put(route('settings.helpdesk.sla.update'), ['policies' => ['urgent' => $times('0.5', '3'), 'low' => $times(null, null)]])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('helpdesk_sla_policies', ['team_id' => null, 'priority' => 'urgent', 'first_response_minutes' => 30, 'resolution_minutes' => 180]);
        $this->assertSame(0, SlaPolicy::query()->where('priority', 'low')->count());
        $this->put(route('settings.helpdesk.sla.update'), ['policies' => ['high' => $times('1', null)]])->assertSessionHasErrors();
    }
}
