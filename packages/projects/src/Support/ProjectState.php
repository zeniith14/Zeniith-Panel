<?php

namespace Modules\Projects\Support;

use App\Models\User;
use App\Support\Documents\DocumentLinkRegistry;
use Modules\Projects\Models\Milestone;
use Modules\Projects\Models\Project;
use Modules\Projects\Models\Task;

/** Tutto ciò che la pagina del progetto mostra, in un solo blocco. */
final class ProjectState
{
    /** I collegamenti ammessi per un'attività. */
    public const LINKS = ['work_order', 'ticket'];

    public function __construct(private readonly DocumentLinkRegistry $targets) {}

    /** @return array<string, mixed> */
    public function of(Project $project, User $user): array
    {
        $tasks = $project->tasks()->with(['assignee', 'dependencies:id'])->get();

        return [
            'canEdit' => $user->can('projects.edit'),
            'tasks' => $tasks->map(fn (Task $task): array => [
                'id' => $task->id,
                'title' => $task->title,
                'status' => $task->status,
                'priority' => $task->priority,
                'parent_id' => $task->parent_id,
                'milestone_id' => $task->project_milestone_id,
                'assignee_id' => $task->assignee_id,
                'assignee' => $task->assignee?->name,
                'start_date' => $task->start_date?->toDateString(),
                'end_date' => $task->end_date?->toDateString(),
                'estimated_hours' => $task->estimated_hours === null ? null : (float) $task->estimated_hours,
                'progress' => $task->progress,
                'depends_on' => $task->dependencies->modelKeys(),
                'linked_type' => $task->linked_type,
                'link' => $this->link($task),
            ])->all(),
            'milestones' => $project->milestones()->get()->map(fn (Milestone $milestone): array => [
                'id' => $milestone->id, 'name' => $milestone->name, 'due_date' => $milestone->due_date?->toDateString(),
            ])->all(),
            'users' => User::query()->orderBy('name')->get(['id', 'name'])->toArray(),
            'statuses' => Task::STATUSES,
            'priorities' => Task::PRIORITIES,
            'linkTypes' => collect($this->targets->all())->only(self::LINKS)->map->label()->all(),
        ];
    }

    /** @return array{title: string, url: string|null}|null */
    private function link(Task $task): ?array
    {
        if ($task->linked_id === null) {
            return null;
        }

        $target = $this->targets->get($task->linked_type)?->describe($task->linked_id);

        return $target === null ? null : ['title' => $target['title'], 'url' => $target['url']];
    }
}
