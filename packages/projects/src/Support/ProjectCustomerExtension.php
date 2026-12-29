<?php

namespace Modules\Projects\Support;

use App\Models\Customer;
use App\Support\CustomerExtensions\CustomerExtension;
use Modules\Projects\Models\Project;

final class ProjectCustomerExtension extends CustomerExtension
{
    public function tab(Customer $customer): ?array
    {
        if (auth()->user()?->can('projects.view') !== true) {
            return null;
        }

        $projects = Project::query()->where('customer_id', $customer->id)->latest('id')->get();

        return [
            'key' => 'projects',
            'label' => 'Progetti',
            'count' => $projects->count(),
            'view' => 'projects::customer-tab',
            'data' => ['projects' => $projects, 'customer' => $customer],
        ];
    }
}
