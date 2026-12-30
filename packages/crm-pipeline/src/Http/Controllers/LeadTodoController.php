<?php

namespace Modules\CrmPipeline\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreRecordActivityRequest;
use App\Models\RecordActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\CrmPipeline\Models\Lead;
use Modules\CrmPipeline\Models\LeadActivity;
use Modules\CrmPipeline\Support\LeadPresenter;

/** Le cose da fare su un lead: chiamare, scrivere, incontrare entro una data. */
class LeadTodoController extends Controller
{
    public function __construct(private readonly LeadPresenter $presenter) {}

    public function index(Lead $lead): JsonResponse
    {
        return $this->respond($lead);
    }

    public function store(StoreRecordActivityRequest $request, Lead $lead): JsonResponse
    {
        $data = $request->validated();
        $data['assigned_to_id'] ??= $lead->owner_id ?? $request->user()->id;

        $lead->todos()->create([...$data, 'created_by_id' => $request->user()->id]);

        return $this->respond($lead);
    }

    public function update(StoreRecordActivityRequest $request, Lead $lead, int $todo): JsonResponse
    {
        $lead->todos()->open()->findOrFail($todo)->update($request->validated());

        return $this->respond($lead);
    }

    /** Fatta: resta nella storia del lead. */
    public function complete(Request $request, Lead $lead, int $todo): JsonResponse
    {
        $record = $lead->todos()->open()->findOrFail($todo);
        $record->update(['completed_at' => now(), 'completed_by_id' => $request->user()->id]);

        LeadActivity::query()->create([
            'lead_id' => $lead->id,
            'type' => 'todo_done',
            'content' => 'Fatto: '.(RecordActivity::TYPES[$record->type] ?? $record->type).', '.$record->summary,
            'created_by' => $request->user()->id,
        ]);

        return $this->respond($lead);
    }

    public function destroy(Lead $lead, int $todo): JsonResponse
    {
        $lead->todos()->open()->findOrFail($todo)->delete();

        return $this->respond($lead);
    }

    private function respond(Lead $lead): JsonResponse
    {
        return response()->json([
            'todos' => $lead->todos()->open()->with('assignedTo:id,name')->orderBy('due_date')->orderBy('id')->get()
                ->map(fn (RecordActivity $todo): array => [
                    'id' => $todo->id,
                    'type' => $todo->type,
                    'summary' => $todo->summary,
                    'due_date' => $todo->due_date->toDateString(),
                    'assigned_to' => $todo->assignedTo?->only(['id', 'name']),
                ]),
            'lead' => $this->presenter->present($lead->unsetRelation('nextTodo')),
        ]);
    }
}
