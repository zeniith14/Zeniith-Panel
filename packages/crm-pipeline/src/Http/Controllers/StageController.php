<?php

namespace Modules\CrmPipeline\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\CrmPipeline\Models\CrmStage;
use Modules\CrmPipeline\Models\Lead;

/** Configurazione delle fasi di vendita. */
class StageController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);

        CrmStage::query()->create([
            ...$data,
            'key' => CrmStage::keyFor($data['name']),
            'position' => (int) CrmStage::query()->open()->max('position') + 1,
            'kind' => 'open',
        ]);

        return $this->respond();
    }

    public function update(Request $request, CrmStage $stage): JsonResponse
    {
        $data = $this->validated($request, $stage);

        // Vinta e persa hanno probabilità fissa: si può solo rinominarle.
        $stage->update($stage->kind === 'open' ? $data : ['name' => $data['name']]);

        return $this->respond();
    }

    public function reorder(Request $request): JsonResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer', 'distinct']])['ids'];
        $open = CrmStage::query()->open()->get()->keyBy('id');

        abort_unless(count($ids) === $open->count() && $open->only($ids)->count() === $open->count(), 422, 'Le fasi sono cambiate. Ricarica la pagina.');

        DB::transaction(function () use ($ids, $open): void {
            foreach (array_values($ids) as $index => $id) {
                $open[$id]->update(['position' => $index + 1]);
            }
        });

        return $this->respond();
    }

    /** Si eliminano solo le fasi aperte; i lead passano in un'altra fase aperta. */
    public function destroy(Request $request, CrmStage $stage): JsonResponse
    {
        abort_unless($stage->kind === 'open', 422, 'Le fasi Vinto e Perso non si eliminano.');

        $target = $request->validate([
            'move_to' => ['required', 'string', Rule::exists('crm_stages', 'key')->where('kind', 'open')->whereNot('id', $stage->id)],
        ], ['move_to.*' => 'Scegli la fase in cui spostare i lead.'])['move_to'];

        DB::transaction(function () use ($stage, $target): void {
            Lead::query()->where('stage', $stage->key)->update(['stage' => $target, 'stage_changed_at' => now()]);
            $stage->delete();
        });

        return $this->respond();
    }

    /**
     * @return array{name: string, probability: int}
     */
    private function validated(Request $request, ?CrmStage $stage = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('crm_stages', 'name')->ignore($stage)],
            'probability' => ['required', 'integer', 'between:0,100'],
        ], [
            'name.required' => 'Scrivi il nome della fase.',
            'name.unique' => 'Esiste già una fase con questo nome.',
            'probability.*' => 'La probabilità è un numero da 0 a 100.',
        ]);
    }

    private function respond(): JsonResponse
    {
        return response()->json(['stages' => CrmStage::query()->ordered()->get(['id', 'key', 'name', 'probability', 'kind'])]);
    }
}
