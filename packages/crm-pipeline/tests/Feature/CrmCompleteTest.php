<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\CrmPipeline\Models\CrmStage;
use Modules\CrmPipeline\Models\Lead;
use ReflectionMethod;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CrmCompleteTest extends TestCase
{
    use RefreshDatabase;

    private User $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = User::factory()->create(['role' => 'root']);
    }

    private function userWith(string ...$permissions): User
    {
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        return tap(User::factory()->create())->givePermissionTo($permissions);
    }

    public function test_a_salesperson_sees_and_touches_only_their_own_leads(): void
    {
        $seller = $this->userWith('leads.view', 'leads.create', 'leads.edit');
        $mine = Lead::factory()->create(['owner_id' => $seller->id]);
        $other = Lead::factory()->create(['owner_id' => $this->root->id]);
        $this->actingAs($seller);

        $this->getJson(route('leads.board'))->assertJsonCount(1, 'leads')->assertJsonPath('leads.0.id', $mine->id);
        $this->getJson(route('leads.activities.index', $other))->assertNotFound();
        $this->getJson(route('leads.todos.index', $other))->assertNotFound();
        $this->patchJson(route('leads.stage', $other), ['stage' => 'proposal'])->assertNotFound();
        $this->patchJson(route('leads.update', $mine), ['company_name' => 'Ceduto', 'owner_id' => $this->root->id])
            ->assertJsonValidationErrorFor('owner_id');
        $this->patchJson(route('leads.update', $mine), ['company_name' => 'Mio', 'owner_id' => null])->assertOk();
        $this->assertSame($seller->id, $mine->fresh()->owner_id);
    }

    public function test_the_team_permission_shows_the_teammates_and_unassigned_leads(): void
    {
        $manager = $this->userWith('leads.view', 'leads.view_team');
        $seller = User::factory()->create();
        Team::factory()->create(['leader_id' => $manager->id])->members()->attach($seller);
        Lead::factory()->create(['owner_id' => $seller->id]);
        Lead::factory()->create(['owner_id' => null]);
        Lead::factory()->create(['owner_id' => $this->root->id]);

        $this->actingAs($manager)->getJson(route('leads.board'))->assertJsonCount(2, 'leads');
    }

    public function test_stages_can_be_added_renamed_reordered_and_removed(): void
    {
        $this->actingAs($this->root);

        $this->postJson(route('leads.stages.store'), ['name' => 'Trattativa', 'probability' => 80])
            ->assertOk()->assertJsonPath('stages.3.key', 'trattativa');
        $stage = CrmStage::query()->where('key', 'trattativa')->sole();
        $this->patchJson(route('leads.stages.update', $stage), ['name' => 'Negoziazione', 'probability' => 75])->assertOk();

        $ids = CrmStage::query()->open()->ordered()->pluck('id')->reverse()->values()->all();
        $this->putJson(route('leads.stages.reorder'), ['ids' => $ids])->assertOk()->assertJsonPath('stages.0.key', 'trattativa');
        $this->postJson(route('leads.store'), ['company_name' => 'Prima fase'])->assertJsonPath('lead.stage', 'trattativa');

        $this->deleteJson(route('leads.stages.destroy', $stage), ['move_to' => 'won'])->assertJsonValidationErrorFor('move_to');
        $this->deleteJson(route('leads.stages.destroy', $stage), ['move_to' => 'new'])->assertOk();
        $this->assertDatabaseHas('leads', ['company_name' => 'Prima fase', 'stage' => 'new']);

        $won = CrmStage::query()->where('key', 'won')->sole();
        $this->deleteJson(route('leads.stages.destroy', $won), ['move_to' => 'new'])->assertUnprocessable();
    }

    public function test_configuring_stages_needs_its_permission(): void
    {
        $this->actingAs($this->userWith('leads.view', 'leads.edit'))
            ->postJson(route('leads.stages.store'), ['name' => 'Altro', 'probability' => 10])
            ->assertForbidden();
    }

    public function test_a_next_activity_is_planned_and_completed(): void
    {
        $this->actingAs($this->root);
        $lead = Lead::factory()->create(['owner_id' => $this->root->id]);

        $id = $this->postJson(route('leads.todos.store', $lead), ['type' => 'call', 'summary' => 'Richiamare', 'due_date' => '2027-01-10'])
            ->assertOk()
            ->assertJsonPath('lead.next_todo.summary', 'Richiamare')
            ->assertJsonPath('todos.0.assigned_to.id', $this->root->id)
            ->json('todos.0.id');

        $this->patchJson(route('leads.todos.complete', [$lead, $id]))
            ->assertOk()
            ->assertJsonPath('lead.next_todo', null)
            ->assertJsonCount(0, 'todos');
        $this->assertDatabaseHas('lead_activities', ['lead_id' => $lead->id, 'type' => 'todo_done']);

        $lead->delete();
        $this->assertDatabaseCount('record_activities', 0);
    }

    public function test_a_quote_creates_the_customer_once_and_leaves_the_stage(): void
    {
        $this->actingAs($this->root);
        $lead = Lead::factory()->stage('proposal')->create(['company_name' => 'Preventivo Srl']);

        $url = $this->postJson(route('leads.quote', $lead))->assertOk()->json('url');
        $this->postJson(route('leads.quote', $lead))->assertOk()->assertJsonPath('url', $url);
        $this->assertSame('proposal', $lead->fresh()->stage);

        $this->postJson(route('leads.convert', $lead))->assertOk()->assertJsonPath('lead.converted', true);
        $this->assertSame(1, Customer::query()->where('name', 'Preventivo Srl')->count());
    }

    public function test_upgrading_lets_roles_keep_seeing_the_whole_pipeline(): void
    {
        Permission::findOrCreate('leads.view', 'web');
        $role = Role::findOrCreate('Vecchio ruolo', 'web');
        $role->givePermissionTo('leads.view');

        $migration = require __DIR__.'/../../database/migrations/2026_12_29_100100_create_crm_stages_table.php';
        (new ReflectionMethod($migration, 'keepWhatRolesAlreadySaw'))->invoke($migration);

        $this->assertTrue($role->fresh()->hasPermissionTo('leads.view_all'));
    }
}
