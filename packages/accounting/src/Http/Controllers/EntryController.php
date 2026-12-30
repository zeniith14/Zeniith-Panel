<?php

namespace Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\LocalDate;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\Entry;
use Modules\Accounting\Support\Ledger;

class EntryController extends Controller
{
    public function __construct(private readonly Ledger $ledger) {}

    public function index(Request $request): View
    {
        $journal = array_key_exists((string) $request->query('journal'), Entry::JOURNALS) ? (string) $request->query('journal') : null;

        return view('accounting::index', [
            'entries' => Entry::query()->with(['lines.account:id,code,name', 'reversal:id,number,reversal_of_id'])
                ->when($journal, fn ($query) => $query->where('journal', $journal))
                ->orderByDesc('entry_date')->orderByDesc('id')->paginate(30)->withQueryString(),
            'accounts' => Account::query()->where('is_active', true)->orderBy('code')->get(),
            'journal' => $journal,
            'today' => LocalDate::today(),
            'lockedUntil' => $this->ledger->lockedUntil(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'journal' => ['required', Rule::in(array_keys(Entry::JOURNALS))],
            'entry_date' => ['required', 'date_format:Y-m-d'],
            'description' => ['required', 'string', 'max:255'],
            'partner' => ['nullable', 'string', 'max:200'],
            'lines' => ['required', 'array', 'max:100'],
            'lines.*.account_id' => ['nullable', 'exists:accounting_accounts,id'],
            'lines.*.debit' => ['nullable', 'decimal:0,2', 'min:0', 'max:999999999'],
            'lines.*.credit' => ['nullable', 'decimal:0,2', 'min:0', 'max:999999999'],
        ]);
        $amounts = collect($data['lines'])->filter(fn (array $line) => filled($line['account_id'] ?? null))
            ->map(fn (array $line): array => ['account_id' => (int) $line['account_id'], 'amount' => bcsub((string) ($line['debit'] ?? '0') ?: '0', (string) ($line['credit'] ?? '0') ?: '0', 2)])
            ->values()->all();

        return $this->attempt(function () use ($data, $amounts, $request): string {
            $entry = $this->ledger->post(collect($data)->except('lines')->all(), $amounts, $request->user());

            return "Registrazione {$entry->number} salvata.";
        });
    }

    public function reverse(Request $request, Entry $ledgerEntry): RedirectResponse
    {
        $data = $request->validate(['entry_date' => ['required', 'date_format:Y-m-d']]);

        return $this->attempt(fn (): string => 'Storno '.$this->ledger->reverse($ledgerEntry, $data['entry_date'], $request->user())->number.' registrato.');
    }

    public function import(Request $request): RedirectResponse
    {
        $data = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from']]);

        return $this->attempt(function () use ($data, $request): string {
            $result = $this->ledger->import(Carbon::parse($data['from']), Carbon::parse($data['to']), $request->user());

            return "Registrati {$result['posted']} movimenti".($result['skipped'] ? ", {$result['skipped']} saltati perché in un periodo chiuso" : '').'.';
        });
    }

    private function attempt(Closure $action): RedirectResponse
    {
        try {
            return back()->with('status', $action());
        } catch (InvalidArgumentException $exception) {
            return back()->withInput()->withErrors(['lines' => $exception->getMessage()]);
        }
    }
}
