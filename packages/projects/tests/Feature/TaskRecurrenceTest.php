<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Projects\Models\Project;
use Modules\Projects\Models\Task;
use Tests\TestCase;

class TaskRecurrenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_closing_a_recurring_task_creates_the_next_one_once(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'root']));
        $project = Project::factory()->create();

        $this->postJson(route('projects.tasks.store', $project), ['title' => 'Backup', 'repeat_unit' => 'month', 'repeat_interval' => 1])
            ->assertJsonValidationErrors('end_date');
        $this->postJson(route('projects.tasks.store', $project), [
            'title' => 'Backup', 'start_date' => '2026-01-30', 'end_date' => '2026-01-31', 'repeat_unit' => 'month', 'repeat_interval' => 1, 'repeat_until' => '2026-03-15',
        ])->assertOk();
        $first = Task::query()->sole();

        $this->patchJson(route('projects.tasks.update', [$project, $first]), ['status' => 'done'])->assertOk();
        $this->patchJson(route('projects.tasks.update', [$project, $first]), ['status' => 'doing'])->assertOk();
        $this->patchJson(route('projects.tasks.update', [$project, $first]), ['status' => 'done'])->assertOk();

        $this->assertSame(2, Task::query()->count());
        $next = Task::query()->whereKeyNot($first->id)->sole();
        $this->assertSame(['todo', 0, '2026-02-28', 'month'], [$next->status, $next->progress, $next->end_date->toDateString(), $next->repeat_unit]);

        // La successiva cadrebbe dopo il limite: non nasce
        $this->patchJson(route('projects.tasks.update', [$project, $next]), ['status' => 'done'])->assertOk();
        $this->assertSame(2, Task::query()->count());
    }
}
