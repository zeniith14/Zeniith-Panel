<?php

namespace Modules\Projects\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Document;
use App\Models\User;
use App\Support\Sequences\SequenceGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Projects\Models\Project;

class ProjectController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(array_keys(Project::STATUSES))],
            'customer_id' => ['nullable', 'exists:customers,id'],
        ]);

        return view('projects::index', [
            'projects' => Project::query()->with(['customer', 'manager'])->withCount(['tasks', 'tasks as done_count' => fn ($query) => $query->where('status', 'done')])
                ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
                ->when($filters['customer_id'] ?? null, fn ($query, $id) => $query->where('customer_id', $id))
                ->latest('id')->paginate(25)->withQueryString(),
            'filters' => $filters,
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name']),
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request, SequenceGenerator $sequences): RedirectResponse
    {
        $data = $this->validated($request);

        $project = DB::transaction(fn (): Project => Project::query()->create([...$data, 'number' => $sequences->next('project')]));

        return to_route('projects.show', $project)->with('status', 'Progetto creato.');
    }

    public function show(Project $project): View
    {
        return view('projects::show', [
            'project' => $project->load(['customer', 'manager', 'document']),
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        $project->update($this->validated($request, $project));

        return back()->with('status', 'Progetto salvato.');
    }

    public function destroy(Project $project): RedirectResponse
    {
        if ($project->timeEntries()->exists()) {
            return back()->withErrors(['project' => 'Il progetto ha ore registrate: segnalo come annullato invece di eliminarlo.']);
        }

        $project->delete();

        return to_route('projects.index')->with('status', "Progetto {$project->number} eliminato.");
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Project $project = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', Rule::in(array_keys(Project::STATUSES))],
            'customer_id' => ['nullable', 'exists:customers,id'],
            'manager_id' => ['nullable', 'exists:users,id'],
            'start_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date', ...$request->filled('start_date') ? ['after_or_equal:start_date'] : []],
            'document_number' => ['nullable', 'string', 'max:100'],
            'hourly_rate' => ['sometimes', 'nullable', 'numeric', 'decimal:0,2', 'between:0,99999999'],
        ]);

        // Ordine o contratto di partenza, scritto col suo numero.
        if (array_key_exists('document_number', $data)) {
            $number = $data['document_number'];
            unset($data['document_number']);
            $data['document_id'] = null;

            if ($number !== null) {
                $document = Document::query()->whereIn('type', ['purchase_order', 'contract'])->where('number', $number)->first()
                    ?? throw ValidationException::withMessages(['document_number' => 'Nessun ordine o contratto con questo numero.']);

                if (($data['customer_id'] ?? null) !== null && $document->customer_id !== (int) $data['customer_id']) {
                    throw ValidationException::withMessages(['document_number' => 'È di un altro cliente.']);
                }

                $data['document_id'] = $document->id;
                $data['customer_id'] ??= $document->customer_id;
            }
        }

        return $data;
    }
}
