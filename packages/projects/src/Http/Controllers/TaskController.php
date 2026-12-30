<?php

namespace Modules\Projects\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\Documents\DocumentLinkRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Projects\Models\Milestone;
use Modules\Projects\Models\Project;
use Modules\Projects\Models\Task;
use Modules\Projects\Models\TaskComment;
use Modules\Projects\Support\ProjectState;
use Modules\Projects\Support\TaskGraph;
use Modules\Projects\Support\TaskRecurrence;

/** Le chiamate della pagina del progetto: ognuna risponde con lo stato aggiornato. */
class TaskController extends Controller
{
    public function __construct(private readonly ProjectState $state, private readonly DocumentLinkRegistry $targets) {}

    public function index(Request $request, Project $project): JsonResponse
    {
        return $this->respond($request, $project);
    }

    public function store(Request $request, Project $project): JsonResponse
    {
        $this->save($request, $project, new Task(['project_id' => $project->id]));

        return $this->respond($request, $project);
    }

    public function update(Request $request, Project $project, Task $task): JsonResponse
    {
        $this->save($request, $project, $task);

        return $this->respond($request, $project);
    }

    public function destroy(Request $request, Project $project, Task $task): JsonResponse
    {
        // Le sotto-attività e le dipendenze se ne vanno con lei.
        $task->delete();

        return $this->respond($request, $project);
    }

    public function storeComment(Request $request, Project $project, Task $task): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        TaskComment::query()->create(['project_task_id' => $task->id, 'user_id' => $request->user()->id, 'body' => $data['body']]);

        return $this->respond($request, $project);
    }

    public function storeMilestone(Request $request, Project $project): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:150'], 'due_date' => ['nullable', 'date']]);
        $project->milestones()->create($data);

        return $this->respond($request, $project);
    }

    public function destroyMilestone(Request $request, Project $project, Milestone $milestone): JsonResponse
    {
        $milestone->delete();

        return $this->respond($request, $project);
    }

    private function respond(Request $request, Project $project): JsonResponse
    {
        return response()->json($this->state->of($project, $request->user()));
    }

    private function save(Request $request, Project $project, Task $task): void
    {
        $required = $task->exists ? 'sometimes' : 'required';
        $inProject = Rule::exists('project_tasks', 'id')->where('project_id', $project->id);

        $data = $request->validate([
            'title' => [$required, 'required', 'string', 'max:200'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'status' => ['sometimes', Rule::in(array_keys(Task::STATUSES))],
            'priority' => ['sometimes', Rule::in(array_keys(Task::PRIORITIES))],
            'parent_id' => ['sometimes', 'nullable', 'integer', $inProject],
            'milestone_id' => ['sometimes', 'nullable', Rule::exists('project_milestones', 'id')->where('project_id', $project->id)],
            'assignee_id' => ['sometimes', 'nullable', 'exists:users,id'],
            'start_date' => ['sometimes', 'nullable', 'date'],
            'end_date' => ['sometimes', 'nullable', 'date'],
            'estimated_hours' => ['sometimes', 'nullable', 'numeric', 'decimal:0,2', 'between:0,999999'],
            'progress' => ['sometimes', 'integer', 'between:0,100'],
            'linked_type' => ['sometimes', 'nullable', Rule::in(array_keys(array_intersect_key($this->targets->all(), array_flip(ProjectState::LINKS))))],
            'linked_code' => ['sometimes', 'nullable', 'string', 'max:100'],
            'repeat_unit' => ['sometimes', 'nullable', Rule::in(array_keys(Task::REPEAT_UNITS))],
            'repeat_interval' => ['sometimes', 'nullable', 'integer', 'between:1,365'],
            'repeat_until' => ['sometimes', 'nullable', 'date'],
            'depends_on' => ['sometimes', 'array', 'max:50'],
            'depends_on.*' => ['integer', 'distinct', $inProject],
        ]);

        DB::transaction(function () use ($project, $task, $data): void {
            // Il blocco sul progetto mette in fila chi cambia i legami insieme.
            Project::query()->lockForUpdate()->findOrFail($project->id);

            $attributes = collect($data)->except(['milestone_id', 'linked_type', 'linked_code', 'depends_on'])->all();

            if (array_key_exists('milestone_id', $data)) {
                $attributes['project_milestone_id'] = $data['milestone_id'];
            }

            $task->fill($attributes + $this->link($data, $task));

            if ($task->start_date !== null && $task->end_date !== null && $task->end_date->isBefore($task->start_date)) {
                throw ValidationException::withMessages(['end_date' => 'La fine viene prima dell\'inizio.']);
            }

            if ($task->repeat_unit !== null && $task->end_date === null) {
                throw ValidationException::withMessages(['end_date' => 'Per ripetere un\'attività serve la data di fine.']);
            }

            if ($task->status === 'done') {
                $task->progress = 100;
            }

            $justDone = $task->status === 'done' && (! $task->exists || $task->getOriginal('status') !== 'done');

            if ($task->exists && $task->parent_id !== null) {
                $parents = Task::query()->where('project_id', $project->id)->where('id', '!=', $task->id)->pluck('parent_id', 'id')
                    ->filter()->map(fn (int $parent): array => [$parent])->all();

                if (TaskGraph::reaches($parents, (int) $task->parent_id, $task->id)) {
                    throw ValidationException::withMessages(['parent_id' => 'Un\'attività non può stare sotto se stessa.']);
                }
            }

            $task->save();

            if (array_key_exists('depends_on', $data)) {
                $this->syncDependencies($project, $task, array_map(intval(...), $data['depends_on']));
            }

            if ($justDone) {
                TaskRecurrence::spawn($task);
            }
        });
    }

    /** @param  list<int>  $dependsOn */
    private function syncDependencies(Project $project, Task $task, array $dependsOn): void
    {
        $edges = [];

        foreach (DB::table('task_dependencies')->whereIn('task_id', $project->tasks()->pluck('id'))->where('task_id', '!=', $task->id)->get() as $row) {
            $edges[(int) $row->task_id][] = (int) $row->depends_on_id;
        }

        foreach ($dependsOn as $id) {
            if (TaskGraph::reaches($edges, $id, $task->id)) {
                throw ValidationException::withMessages(['depends_on' => 'Le dipendenze formerebbero un cerchio.']);
            }
        }

        $task->dependencies()->sync($dependsOn);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function link(array $data, Task $task): array
    {
        if (! array_key_exists('linked_type', $data)) {
            return [];
        }

        if ($data['linked_type'] === null) {
            return ['linked_type' => null, 'linked_id' => null];
        }

        // Senza un nuovo codice resta il collegamento che c'è.
        if (blank($data['linked_code'] ?? null)) {
            return $data['linked_type'] === $task->linked_type ? [] : ['linked_type' => null, 'linked_id' => null];
        }

        $id = $this->targets->get($data['linked_type'])->find($data['linked_code'])
            ?? throw ValidationException::withMessages(['linked_code' => 'Codice non trovato.']);

        return ['linked_type' => $data['linked_type'], 'linked_id' => $id];
    }
}
