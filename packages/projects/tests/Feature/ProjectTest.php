<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Helpdesk\Models\Ticket;
use Modules\Projects\Models\Project;
use Modules\Projects\Models\Task;
use Tests\TestCase;

class ProjectTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create(['role' => 'root']));
        $this->project = Project::factory()->create();
    }

    public function test_a_project_gets_its_code_and_shows_up_on_the_customer(): void
    {
        $customer = Customer::factory()->create(['status' => 'active']);

        $this->post(route('projects.store'), ['name' => 'Nuova rete', 'status' => 'planned', 'customer_id' => $customer->id])->assertSessionHasNoErrors();
        $project = Project::query()->where('name', 'Nuova rete')->sole();

        $this->assertMatchesRegularExpression('/^PRJ-\d{4}-0001$/', $project->number);
        $this->get(route('projects.index'))->assertOk()->assertSee('Nuova rete');
        $this->get(route('projects.show', $project))->assertOk()->assertSee('project-board');
        $this->get(route('clients.show', $customer))->assertOk()->assertSee($project->number);
        $this->post(route('projects.store'), ['name' => 'X', 'status' => 'planned', 'document_number' => 'NO'])->assertSessionHasErrors('document_number');
    }

    public function test_subtasks_and_dependencies_cannot_form_a_circle(): void
    {
        [$a, $b, $c] = [$this->task('A'), $this->task('B'), $this->task('C')];

        $this->change($b, ['depends_on' => [$a->id], 'parent_id' => $a->id])->assertOk();
        $this->change($c, ['depends_on' => [$b->id], 'parent_id' => $b->id])->assertOk();

        $this->change($a, ['depends_on' => [$c->id]])->assertJsonValidationErrors('depends_on');
        $this->change($a, ['depends_on' => [$a->id]])->assertJsonValidationErrors('depends_on');
        $this->change($a, ['parent_id' => $c->id])->assertJsonValidationErrors('parent_id');
        $this->assertSame(0, $a->dependencies()->count());
        $this->assertNull($a->refresh()->parent_id);
    }

    public function test_a_task_keeps_its_dates_in_order_and_links_to_a_work_order(): void
    {
        $task = $this->task('Posa');
        $order = WorkOrder::factory()->create(['code' => 'WO-PROVA']);

        $this->change($task, ['start_date' => '2027-02-10', 'end_date' => '2027-02-01'])->assertJsonValidationErrors('end_date');
        $this->change($task, ['linked_type' => 'work_order', 'linked_code' => 'MANCA'])->assertJsonValidationErrors('linked_code');
        $this->change($task, ['linked_type' => 'work_order', 'linked_code' => 'WO-PROVA', 'status' => 'done'])->assertOk()->assertJsonPath('tasks.0.progress', 100);

        $this->assertSame($order->id, $task->refresh()->linked_id);
        $this->get(route('work-orders.show', $order))->assertOk()->assertSee($this->project->number);
    }

    public function test_a_linked_ticket_shows_its_task(): void
    {
        $ticket = Ticket::factory()->create(['number' => 'TK-PROVA']);
        $task = $this->task('Sopralluogo');

        $this->change($task, ['linked_type' => 'ticket', 'linked_code' => 'TK-PROVA'])->assertOk();

        $this->getJson(route('tickets.detail', $ticket))->assertOk()->assertJsonPath('ticket.related.0.title', $this->project->number.': Sopralluogo');
    }

    public function test_a_task_of_another_project_is_not_reachable(): void
    {
        $task = $this->task('A');
        $other = Project::factory()->create();

        $this->patchJson(route('projects.tasks.update', [$other, $task]), ['title' => 'x'])->assertNotFound();
        $this->postJson(route('projects.tasks.store', $other), ['title' => 'x', 'parent_id' => $task->id])->assertJsonValidationErrors('parent_id');
    }

    public function test_it_needs_permission(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'user']));

        $this->get(route('projects.index'))->assertForbidden();
        $this->postJson(route('projects.tasks.store', $this->project), ['title' => 'x'])->assertForbidden();
    }

    private function task(string $title): Task
    {
        $this->postJson(route('projects.tasks.store', $this->project), ['title' => $title])->assertOk();

        return Task::query()->where('title', $title)->sole();
    }

    /** @param array<string, mixed> $data */
    private function change(Task $task, array $data)
    {
        return $this->patchJson(route('projects.tasks.update', [$this->project, $task]), $data);
    }

    public function test_a_task_has_a_description_comments_and_shows_among_the_assignees_tasks(): void
    {
        $task = $this->task('Cablaggio');
        $colleague = User::factory()->create(['role' => 'root']);
        $this->change($task, ['description' => 'Due prese per stanza', 'assignee_id' => $colleague->id, 'end_date' => '2020-01-10'])->assertOk();

        $this->actingAs($colleague);
        $this->postJson(route('projects.tasks.comments.store', [$this->project, $task]), ['body' => 'Manca il materiale'])
            ->assertOk()->assertJsonPath('tasks.0.comments.0.body', 'Manca il materiale')->assertJsonPath('tasks.0.description', 'Due prese per stanza');
        $this->get(route('projects.mine'))->assertOk()->assertSee('Cablaggio')->assertSee('in ritardo dal');

        $this->change($task, ['status' => 'done'])->assertOk();
        $this->get(route('projects.mine'))->assertDontSee('Cablaggio');
        $this->postJson(route('projects.tasks.comments.store', [Project::factory()->create(), $task]), ['body' => 'x'])->assertNotFound();
    }
}
