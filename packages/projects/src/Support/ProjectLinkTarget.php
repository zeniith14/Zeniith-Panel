<?php

namespace Modules\Projects\Support;

use App\Support\Documents\CoreLinkTarget;
use Modules\Projects\Models\Project;

final class ProjectLinkTarget
{
    public static function make(): CoreLinkTarget
    {
        return new CoreLinkTarget('project', 'Progetto', 'number',
            fn () => Project::query(),
            fn (Project $project): array => ['title' => "{$project->number} {$project->name}", 'url' => route('projects.show', $project), 'customer_id' => $project->customer_id]);
    }
}
