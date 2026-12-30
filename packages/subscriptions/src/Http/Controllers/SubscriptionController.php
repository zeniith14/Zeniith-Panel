<?php

namespace Modules\Subscriptions\Http\Controllers;

use App\Contracts\InvoiceDelivery;
use App\Contracts\InvoiceDrafter;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Support\Sales\LineBuilder;
use App\Support\Sequences\SequenceGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use InvalidArgumentException;
use Modules\Subscriptions\Http\Requests\SubscriptionRequest;
use Modules\Subscriptions\Models\Subscription;
use Modules\Subscriptions\Models\SubscriptionRenewal;
use Modules\Subscriptions\Support\SubscriptionLifecycle;
use Modules\Subscriptions\Support\SubscriptionMetrics;

class SubscriptionController extends Controller
{
    public function index(Request $request, SubscriptionMetrics $metrics): View
    {
        $filters = $request->validate([
            'status' => ['nullable', 'in:'.implode(',', array_keys(Subscription::STATUSES))],
            'customer_id' => ['nullable', 'exists:customers,id'],
        ]);

        return view('subscriptions::index', [
            'subscriptions' => Subscription::query()
                ->with(['customer', 'taxSummaries'])
                ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
                ->when($filters['customer_id'] ?? null, fn ($query, $id) => $query->where('customer_id', $id))
                ->orderBy('next_billing_date')->orderBy('id')
                ->paginate(25)->withQueryString(),
            'metrics' => $metrics->summary(),
            'filters' => $filters,
            'unpaid' => $this->unpaidRenewals(),
        ]);
    }

    /** @return Collection<int, array{renewal: SubscriptionRenewal, overdue: bool}> Rinnovi fatturati e non ancora pagati. */
    private function unpaidRenewals(): Collection
    {
        if (! app()->bound(InvoiceDelivery::class)) {
            return collect();
        }

        $unpaid = app(InvoiceDelivery::class)->unpaid(SubscriptionRenewal::query()->whereNotNull('invoice_id')->pluck('invoice_id')->all());

        return SubscriptionRenewal::query()->whereIn('invoice_id', array_keys($unpaid))->with('subscription.customer')
            ->orderBy('period_start')->get()->toBase()
            ->map(fn (SubscriptionRenewal $renewal): array => ['renewal' => $renewal, 'overdue' => $unpaid[$renewal->invoice_id]]);
    }

    public function create(Request $request): View
    {
        return view('subscriptions::form', [
            'subscription' => null,
            'customer' => Customer::query()->find($request->integer('customer_id')),
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(SubscriptionRequest $request, LineBuilder $lines, SequenceGenerator $sequences): RedirectResponse
    {
        $data = $request->validated();

        try {
            $totals = $lines->build($data['lines'], Customer::query()->findOrFail($data['customer_id']));
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['lines' => $exception->getMessage()])->withInput();
        }

        $subscription = DB::transaction(function () use ($data, $totals, $sequences, $request): Subscription {
            $subscription = Subscription::query()->create([
                ...collect($data)->except('lines')->all(),
                'number' => $sequences->next('subscription'),
                'status' => 'active',
                'next_billing_date' => $data['start_date'],
                'billing_anchor_day' => $data['align_to_calendar'] ? 1 : (int) date('j', strtotime($data['start_date'])),
                'created_by' => $request->user()->id,
            ]);
            $subscription->saveTotals($totals);

            return $subscription;
        });

        return to_route('subscriptions.show', $subscription)->with('status', 'Abbonamento creato.');
    }

    public function show(Subscription $subscription): View
    {
        $drafter = app()->bound(InvoiceDrafter::class) ? app(InvoiceDrafter::class) : null;
        $subscription->load(['customer', 'site', 'renewals']);

        return view('subscriptions::show', [
            'subscription' => $subscription,
            'totals' => $subscription->storedTotals(),
            'invoices' => $subscription->renewals->whereNotNull('invoice_id')
                ->mapWithKeys(fn ($renewal): array => [$renewal->id => $drafter?->label($renewal->invoice_id)]),
            'hasBilling' => $drafter !== null,
            'unpaid' => app()->bound(InvoiceDelivery::class)
                ? app(InvoiceDelivery::class)->unpaid($subscription->renewals->pluck('invoice_id')->filter()->values()->all())
                : [],
        ]);
    }

    public function edit(Subscription $subscription): View
    {
        abort_unless($subscription->isOpen(), 403, 'Un abbonamento chiuso non si modifica.');

        return view('subscriptions::form', [
            'subscription' => $subscription,
            'customer' => $subscription->customer,
            'customers' => collect(),
        ]);
    }

    public function update(SubscriptionRequest $request, Subscription $subscription, LineBuilder $lines): RedirectResponse
    {
        abort_unless($subscription->isOpen(), 403, 'Un abbonamento chiuso non si modifica.');
        $data = $request->validated();

        try {
            $totals = $lines->build($data['lines'], $subscription->customer);
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['lines' => $exception->getMessage()])->withInput();
        }

        DB::transaction(function () use ($subscription, $data, $totals): void {
            $subscription->update(collect($data)->except('lines')->all());
            $subscription->saveTotals($totals);
        });

        return to_route('subscriptions.show', $subscription)->with('status', 'Modifiche salvate. Valgono dal prossimo rinnovo.');
    }

    public function transition(Request $request, Subscription $subscription, SubscriptionLifecycle $lifecycle): RedirectResponse
    {
        try {
            $lifecycle->apply($subscription, (string) $request->input('action'));
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['action' => $exception->getMessage()]);
        }

        return back()->with('status', 'Stato aggiornato.');
    }

    public function destroy(Subscription $subscription): RedirectResponse
    {
        abort_if($subscription->renewals()->exists(), 403, 'Ha già dei rinnovi: si può solo disdire.');

        $subscription->delete();

        return to_route('subscriptions.index')->with('status', 'Abbonamento eliminato.');
    }
}
