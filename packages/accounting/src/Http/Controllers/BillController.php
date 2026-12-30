<?php

namespace Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\LocalDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\Bill;
use Modules\Accounting\Support\Ledger;

/** Fatture di acquisto: registrazione e pagamento, ciascuno con la sua scrittura. */
class BillController extends Controller
{
    public function __construct(private readonly Ledger $ledger) {}

    public function index(Request $request): View
    {
        $paid = $request->boolean('paid');

        return view('accounting::bills', [
            'bills' => Bill::query()->when($paid, fn ($query) => $query->whereNotNull('payment_entry_id'), fn ($query) => $query->whereNull('payment_entry_id'))
                ->orderBy('due_date')->orderByDesc('id')->paginate(30)->withQueryString(),
            'accounts' => Account::query()->where('is_active', true)->whereIn('type', ['expense', 'asset'])->where(fn ($query) => $query->whereNull('role')->orWhere('role', 'purchases'))->orderByDesc('role')->orderBy('code')->get(),
            'paid' => $paid,
            'today' => LocalDate::today(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'supplier' => ['required', 'string', 'max:200'],
            'number' => ['required', 'string', 'max:60'],
            'bill_date' => ['required', 'date_format:Y-m-d'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'net' => ['required', 'decimal:0,2', 'gt:0', 'max:999999999'],
            'tax' => ['required', 'decimal:0,2', 'min:0', 'max:999999999'],
            'account_id' => ['required', 'exists:accounting_accounts,id'],
        ]);
        if (Bill::query()->where('supplier', $data['supplier'])->where('number', $data['number'])->whereDate('bill_date', $data['bill_date'])->exists()) {
            return back()->withInput()->withErrors(['number' => 'Questa fattura è già registrata.']);
        }

        try {
            DB::transaction(function () use ($data, $request): void {
                $gross = bcadd($data['net'], $data['tax'], 2);
                $entry = $this->ledger->post(
                    ['journal' => 'purchases', 'entry_date' => $data['bill_date'], 'description' => mb_substr("Fattura di acquisto {$data['number']}", 0, 255), 'partner' => $data['supplier']],
                    [
                        ['account_id' => (int) $data['account_id'], 'amount' => bcadd($data['net'], '0', 2)],
                        ['account_id' => $this->ledger->roleAccount('vat_in'), 'amount' => bcadd($data['tax'], '0', 2)],
                        ['account_id' => $this->ledger->roleAccount('payable'), 'amount' => bcsub('0', $gross, 2)],
                    ],
                    $request->user(),
                );
                Bill::query()->create($data + ['entry_id' => $entry->id]);
            });
        } catch (InvalidArgumentException $exception) {
            return back()->withInput()->withErrors(['net' => $exception->getMessage()]);
        }

        return back()->with('status', 'Fattura di acquisto registrata.');
    }

    public function pay(Request $request, Bill $ledgerBill): RedirectResponse
    {
        $data = $request->validate(['entry_date' => ['required', 'date_format:Y-m-d'], 'method' => ['required', Rule::in(['bank', 'cash'])]]);

        try {
            DB::transaction(function () use ($ledgerBill, $data, $request): void {
                $locked = Bill::query()->lockForUpdate()->findOrFail($ledgerBill->id);
                if ($locked->payment_entry_id !== null) {
                    throw new InvalidArgumentException('La fattura è già pagata.');
                }
                $entry = $this->ledger->post(
                    ['journal' => $data['method'], 'entry_date' => $data['entry_date'], 'description' => mb_substr("Pagamento fattura {$locked->number}", 0, 255), 'partner' => $locked->supplier],
                    [
                        ['account_id' => $this->ledger->roleAccount('payable'), 'amount' => $locked->gross()],
                        ['account_id' => $this->ledger->roleAccount($data['method']), 'amount' => bcsub('0', $locked->gross(), 2)],
                    ],
                    $request->user(),
                );
                $locked->update(['payment_entry_id' => $entry->id]);
            });
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['entry_date' => $exception->getMessage()]);
        }

        return back()->with('status', 'Pagamento registrato.');
    }
}
