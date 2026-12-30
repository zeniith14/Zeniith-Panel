<?php

namespace Modules\Projects\Support;

use App\Models\User;
use App\Support\Documents\DocumentLinkRegistry;
use Modules\Projects\Models\Milestone;
use Modules\Projects\Models\Project;
use Modules\Projects\Models\Task;
use Modules\Projects\Models\TaskComment;
use Modules\Projects\Models\TimeEntry;

/** Tutto ciò che la pagina del progetto mostra, in un solo blocco. */
final class ProjectState
{
    /** I collegamenti ammessi per un'attività. */
    public const LINKS = ['work_order', 'ticket'];

    public function __construct(private readonly DocumentLinkRegistry $targets) {}

    /** @return array<string, mixed> */
    public function of(Project $project, User $user): array
    {
        $tasks = $project->tasks()->with(['assignee', 'dependencies:id', 'comments.author:id,name'])->get();

        $logged = TimeEntry::query()->where('project_id', $project->id)->whereNotNull('project_task_id')
            ->selectRaw('project_task_id, sum(hours) as total')->groupBy('project_task_id')->pluck('total', 'project_task_id');

        return [
            'canEdit' => $user->can('projects.edit'),
            'tasks' => $tasks->map(fn (Task $task): array => [
                'id' => $task->id,
                'title' => $task->title,
                'description' => $task->description,
                'comments' => $task->comments->map(fn (TaskComment $comment): array => [
                    'id' => $comment->id,
                    'author' => $comment->author?->name,
                    'body' => $comment->body,
                    'at' => $comment->created_at->toDisplayTimezone()->format('d/m/Y H:i'),
                ])->all(),
                'status' => $task->status,
                'priority' => $task->priority,
                'parent_id' => $task->parent_id,
                'milestone_id' => $task->project_milestone_id,
                'assignee_id' => $task->assignee_id,
                'assignee' => $task->assignee?->name,
                'start_date' => $task->start_date?->toDateString(),
                'end_date' => $task->end_date?->toDateString(),
                'estimated_hours' => $task->estimated_hours === null ? null : (float) $task->estimated_hours,
                'logged_hours' => (float) ($logged[$task->id] ?? 0),
                'progress' => $task->progress,
                'repeat_unit' => $task->repeat_unit,
                'repeat_interval' => $task->repeat_interval,
                'repeat_until' => $task->repeat_until?->toDateString(),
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
            'repeatUnits' => Task::REPEAT_UNITS,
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
