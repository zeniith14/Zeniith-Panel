<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreWorkOrderOperationTemplateRequest;
use App\Models\WorkOrderOperationTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class WorkOrderOperationTemplateController extends Controller
{
    public function index(): View
    {
        return view('settings.work-order-operation-templates.index', [
            'templates' => WorkOrderOperationTemplate::query()->with('materials')->orderBy('name')->get(),
        ]);
    }

    public function store(StoreWorkOrderOperationTemplateRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $template = WorkOrderOperationTemplate::query()->create([
            ...collect($data)->except('materials')->all(),
            'physical_tests' => $this->lines($request->string('physical_tests_text')->toString()),
            'functional_tests' => $this->lines($request->string('functional_tests_text')->toString()),
        ]);
        foreach ($data['materials'] ?? [] as $position => $material) {
            $template->materials()->create([...$material, 'position' => $position]);
        }

        return back()->with('status', 'Lavorazione e checklist materiali salvate.');
    }

    /** @return list<string> */
    private function lines(string $value): array
    {
        return array_values(array_filter(array_map(trim(...), preg_split('/\R/', $value) ?: [])));
    }
}
