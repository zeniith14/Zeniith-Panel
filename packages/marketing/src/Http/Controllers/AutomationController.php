<?php

namespace Modules\Marketing\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Marketing\Models\MarketingAutomation;
use Modules\Marketing\Models\MarketingList;

class AutomationController extends Controller
{
    public function index(): View
    {
        return view('marketing::automations', [
            'automations' => MarketingAutomation::query()->with(['steps', 'list:id,name'])->latest()->orderByDesc('id')->get(),
            'lists' => MarketingList::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        MarketingAutomation::query()->create($request->validate(['name' => ['required', 'string', 'max:150'], 'list_id' => ['required', 'exists:marketing_lists,id']]));

        return back()->with('status', 'Sequenza creata: aggiungi le email.');
    }

    public function step(Request $request, MarketingAutomation $automation): RedirectResponse
    {
        $automation->steps()->create($request->validate([
            'delay_days' => ['required', 'integer', 'min:0', 'max:365'],
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:20000'],
        ]));

        return back()->with('status', 'Email aggiunta.');
    }

    public function toggle(MarketingAutomation $automation): RedirectResponse
    {
        if ($automation->active_since === null && ! $automation->steps()->exists()) {
            return back()->withErrors(['name' => 'Aggiungi almeno un’email prima di accenderla.']);
        }
        $automation->update(['active_since' => $automation->active_since === null ? now() : null]);

        return back()->with('status', $automation->active_since ? 'Sequenza accesa.' : 'Sequenza spenta.');
    }
}
