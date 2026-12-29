<?php

namespace Modules\Projects\Support;

use App\Contracts\TicketRelatedRecords;
use App\Models\User;
use Modules\Projects\Models\Task;

final class TicketTasks implements TicketRelatedRecords
{
    public function forTicket(int $ticketId, User $viewer): array
    {
        if (! $viewer->can('projects.view')) {
            return [];
        }

        return Task::query()->with('project')->where('linked_type', 'ticket')->where('linked_id', $ticketId)->get()
            ->map(fn (Task $task): array => ['title' => "{$task->project->number}: {$task->title}", 'url' => route('projects.show', $task->project_id)])
            ->all();
    }
}
