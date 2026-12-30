<?php

namespace Modules\Projects\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\LocalDate;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Projects\Models\Task;

/** Le attività aperte assegnate a chi guarda, di tutti i progetti, per scadenza. */
class MyTaskController extends Controller
{
    public function __invoke(Request $request): View
    {
        return view('projects::mine', [
            'tasks' => Task::query()->where('assignee_id', $request->user()->id)->where('status', '!=', 'done')
                ->with('project:id,number,name')
                // Senza scadenza in fondo, su tutti i database allo stesso modo.
                ->orderByRaw('case when end_date is null then 1 else 0 end')->orderBy('end_date')->orderBy('id')
                ->paginate(50),
            'today' => LocalDate::today()->toDateString(),
        ]);
    }
}
