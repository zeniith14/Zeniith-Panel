<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Todo\Models\Task;
use Tests\TestCase;

class TodoTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_task_can_be_assigned_and_only_its_owner_changes_it(): void
    {
        $boss = User::factory()->create(['role' => 'root']);
        $worker = User::factory()->create();
        $worker->givePermissionTo('todo.use');
        $this->actingAs($boss)->post(route('todo.store'), ['title' => 'Chiamare il fornitore', 'user_id' => $worker->id])->assertSessionHasNoErrors();
        $task = Task::query()->sole();
        $this->post(route('todo.toggle', $task->id))->assertNotFound();
        $this->actingAs($worker)->get(route('todo.index'))->assertOk()->assertSee('Chiamare il fornitore');
        $this->post(route('todo.toggle', $task->id));
        $this->assertNotNull($task->fresh()->done_at);
        $this->get(route('todo.index', ['done' => 1]))->assertSee('Chiamare il fornitore');
    }
}
