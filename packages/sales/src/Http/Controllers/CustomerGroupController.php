<?php

namespace Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Sales\Models\CustomerGroup;

class CustomerGroupController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        CustomerGroup::query()->create($this->validated($request, null));

        return back()->with('status', 'Gruppo creato. Si assegna dalla scheda di modifica del cliente.');
    }

    public function update(Request $request, CustomerGroup $group): RedirectResponse
    {
        $group->update($this->validated($request, $group));

        return back()->with('status', 'Gruppo salvato.');
    }

    public function destroy(CustomerGroup $group): RedirectResponse
    {
        $group->delete();

        return back()->with('status', 'Gruppo eliminato. I clienti restano.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?CustomerGroup $group): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('customer_groups', 'name')->ignore($group)],
            'price_list_id' => ['nullable', Rule::exists('price_lists', 'id')],
        ]);
    }
}
