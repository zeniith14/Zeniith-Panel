<?php

namespace Modules\Marketing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Marketing\Models\MarketingList;
use Modules\Marketing\Models\MarketingSubscriber;
use Modules\Marketing\Models\MarketingSuppression;

class MarketingListController extends Controller
{
    public function index(): View
    {
        $lists = MarketingList::query()
            ->withCount([
                'subscribers as subscribed_count' => fn ($q) => $q->where('status', 'subscribed'),
                'subscribers as unsubscribed_count' => fn ($q) => $q->where('status', 'unsubscribed'),
            ])
            ->orderBy('name')
            ->get();

        return view('marketing::lists.index', [
            'lists' => $lists,
            'suppressions' => MarketingSuppression::query()->orderBy('email')->paginate(30),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $list = MarketingList::query()->create([...$data, 'created_by' => $request->user()->id]);

        return redirect()->route('marketing.lists.show', $list)->with('status', "Lista \"{$list->name}\" creata.");
    }

    public function show(MarketingList $list): View
    {
        $subscribers = $list->subscribers()->with('customer:id,name,code')->paginate(30);

        return view('marketing::lists.show', [
            'list' => $list,
            'subscribers' => $subscribers,
            'statuses' => MarketingSubscriber::STATUSES,
        ]);
    }

    public function storeSubscriber(Request $request, MarketingList $list): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:190'],
            'name' => ['nullable', 'string', 'max:150'],
            'company' => ['nullable', 'string', 'max:160'],
        ]);

        $email = mb_strtolower(trim($data['email']));

        $existing = $list->subscribers()->where('email', $email)->first();
        if ($existing !== null) {
            return back()->withErrors(['email' => 'Questo indirizzo è già presente nella lista.']);
        }

        $list->subscribers()->create([
            'email' => $email,
            'name' => $data['name'] ?? null,
            'company' => $data['company'] ?? null,
            'status' => 'subscribed',
            'unsubscribe_token' => Str::random(48),
        ]);

        return back()->with('status', 'Contatto aggiunto alla lista.');
    }

    /** Importa clienti del gestionale nella lista senza mai ri-iscrivere chi si è disiscritto. */
    public function importCustomers(Request $request, MarketingList $list): RedirectResponse
    {
        $data = $request->validate([
            'only_active' => ['nullable', 'boolean'],
        ]);

        $customers = Customer::query()
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->when($request->boolean('only_active', true), fn ($q) => $q->where('status', 'active'))
            ->get(['id', 'name', 'email']);

        $imported = 0;
        foreach ($customers as $customer) {
            $email = mb_strtolower(trim((string) $customer->email));
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }

            if ($list->subscribers()->where('email', $email)->exists()) {
                continue;
            }

            $list->subscribers()->create([
                'customer_id' => $customer->id,
                'email' => $email,
                'name' => $customer->name,
                'company' => $customer->name,
                'status' => 'subscribed',
                'unsubscribe_token' => Str::random(48),
            ]);
            $imported++;
        }

        return back()->with('status', "Importati {$imported} nuovi contatti dai Clienti.");
    }

    public function updateSubscriberStatus(Request $request, MarketingList $list, MarketingSubscriber $subscriber): RedirectResponse
    {
        abort_unless($subscriber->list_id === $list->id, 404);
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(MarketingSubscriber::STATUSES))]]);

        $subscriber->update([
            'status' => $data['status'],
            'unsubscribed_at' => $data['status'] === 'unsubscribed' ? now() : null,
        ]);

        return back()->with('status', 'Stato contatto aggiornato.');
    }

    public function storeSuppression(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:190'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        MarketingSuppression::add($data['email'], $data['reason'] ?? null);

        return back()->with('status', 'Indirizzo escluso da tutte le campagne.');
    }

    public function destroySuppression(MarketingSuppression $suppression): RedirectResponse
    {
        $suppression->delete();

        return back()->with('status', 'Indirizzo tolto dalla lista di esclusione.');
    }

    public function destroy(MarketingList $list): RedirectResponse
    {
        if ($list->campaigns()->exists()) {
            return back()->withErrors(['list' => 'Impossibile eliminare una lista collegata a campagne esistenti.']);
        }

        $list->delete();

        return redirect()->route('marketing.lists.index')->with('status', 'Lista eliminata.');
    }
}
