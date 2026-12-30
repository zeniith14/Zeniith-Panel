<?php

namespace Modules\CrmPipeline\Http\Middleware;

use App\Support\Visibility\RecordVisibility;
use Closure;
use Illuminate\Http\Request;
use Modules\CrmPipeline\Models\Lead;
use Symfony\Component\HttpFoundation\Response;

/** Un lead che non si può vedere risponde 404, come se non esistesse. */
class EnsureLeadVisible
{
    public function __construct(private readonly RecordVisibility $visibility) {}

    public function handle(Request $request, Closure $next): Response
    {
        $lead = $request->route('lead');

        abort_if($lead instanceof Lead && ! $this->visibility->allows($request->user(), 'leads', $lead->owner_id), 404);

        return $next($request);
    }
}
