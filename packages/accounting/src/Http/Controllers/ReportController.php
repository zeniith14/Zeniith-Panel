<?php

namespace Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\LocalDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\Entry;
use Modules\Accounting\Models\Line;
use Modules\Accounting\Support\Ledger;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(private readonly Ledger $ledger) {}

    public function reports(Request $request): View
    {
        [$from, $to] = $this->period($request);
        // Conto economico sul periodo, situazione patrimoniale da sempre fino alla fine del periodo.
        $period = $this->ledger->balances($from, $to);
        $all = $this->ledger->balances(null, $to);
        $sum = fn ($rows): string => $rows->reduce(fn (string $total, array $row): string => bcadd($total, $row['balance'], 2), '0.00');
        $vat = $period->filter(fn (array $row) => in_array($row['account']->role, ['vat_in', 'vat_out'], true))->keyBy(fn (array $row) => $row['account']->role);

        return view('accounting::reports', [
            'from' => $from,
            'to' => $to,
            'trial' => $period,
            'income' => $period->filter(fn (array $row) => $row['account']->type === 'income'),
            'expenses' => $period->filter(fn (array $row) => $row['account']->type === 'expense'),
            'profit' => bcsub('0', $sum($period->filter(fn (array $row) => in_array($row['account']->type, ['income', 'expense'], true))), 2),
            'balance' => $all->filter(fn (array $row) => in_array($row['account']->type, ['asset', 'liability', 'equity'], true)),
            'result' => bcsub('0', $sum($all->filter(fn (array $row) => in_array($row['account']->type, ['income', 'expense'], true))), 2),
            'vatOut' => bcsub('0', $vat->get('vat_out')['balance'] ?? '0', 2),
            'vatIn' => bcadd($vat->get('vat_in')['balance'] ?? '0', '0', 2),
        ]);
    }

    public function ledger(Request $request, Account $ledgerAccount): View
    {
        [$from, $to] = $this->period($request);
        $opening = Line::query()->where('account_id', $ledgerAccount->id)->join('accounting_entries', 'accounting_entries.id', '=', 'accounting_lines.entry_id')
            ->whereDate('entry_date', '<', $from)->selectRaw('sum(debit) - sum(credit) as balance')->value('balance');
        $rows = Line::query()->where('account_id', $ledgerAccount->id)->join('accounting_entries', 'accounting_entries.id', '=', 'accounting_lines.entry_id')
            ->whereDate('entry_date', '>=', $from)->whereDate('entry_date', '<=', $to)->orderBy('entry_date')->orderBy('accounting_lines.id')
            ->get(['accounting_lines.debit', 'accounting_lines.credit', 'entry_date', 'number', 'description', 'partner']);

        return view('accounting::ledger', ['account' => $ledgerAccount, 'from' => $from, 'to' => $to, 'opening' => number_format((float) $opening, 2, '.', ''), 'rows' => $rows]);
    }

    /** Il libro giornale del periodo, per il commercialista. */
    public function export(Request $request): StreamedResponse
    {
        [$from, $to] = $this->period($request);
        $entries = Entry::query()->with('lines.account')->whereDate('entry_date', '>=', $from)->whereDate('entry_date', '<=', $to)->orderBy('entry_date')->orderBy('id');

        return response()->streamDownload(function () use ($entries): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Data', 'Numero', 'Sezionale', 'Conto', 'Nome conto', 'Dare', 'Avere', 'Descrizione', 'Soggetto'], ';', '"', '');
            // Un testo che comincia con = + - @ in un foglio di calcolo diventerebbe una formula.
            $safe = fn (?string $text): string => preg_match('/^[=+\-@]/', (string) $text) ? "'".$text : (string) $text;
            foreach ($entries->lazy(500) as $entry) {
                foreach ($entry->lines as $line) {
                    fputcsv($out, [$entry->entry_date->format('d/m/Y'), $entry->number, Entry::JOURNALS[$entry->journal], $line->account->code, $safe($line->account->name),
                        str_replace('.', ',', (string) $line->debit), str_replace('.', ',', (string) $line->credit), $safe($entry->description), $safe($entry->partner)], ';', '"', '');
                }
            }
            fclose($out);
        }, "libro-giornale-{$from}-{$to}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function accounts(): View
    {
        return view('accounting::accounts', ['accounts' => Account::query()->orderBy('code')->get(), 'lockedUntil' => $this->ledger->lockedUntil()]);
    }

    public function saveAccount(Request $request, ?Account $ledgerAccount = null): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('accounting_accounts', 'code')->ignore($ledgerAccount?->id)],
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::in(array_keys(Account::TYPES))],
        ]) + ['is_active' => $request->boolean('is_active')];

        if ($ledgerAccount?->exists) {
            // Il tipo cambia il senso dei saldi già registrati; i conti automatici restano attivi.
            if ($ledgerAccount->type !== $data['type'] && Line::query()->where('account_id', $ledgerAccount->id)->exists()) {
                return back()->withErrors(['type' => 'Il conto ha movimenti: il tipo non si cambia.']);
            }
            if ($ledgerAccount->role !== null) {
                $data['is_active'] = true;
                $data['type'] = $ledgerAccount->type;
            }
            $ledgerAccount->update($data);
        } else {
            Account::query()->create($data);
        }

        return back()->with('status', 'Conto salvato.');
    }

    public function lock(Request $request): RedirectResponse
    {
        $data = $request->validate(['locked_until' => ['required', 'date_format:Y-m-d', 'before_or_equal:today']]);
        DB::table('accounting_locks')->insert($data + ['user_id' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);

        return back()->with('status', 'Periodo chiuso.');
    }

    /** @return array{string, string} */
    private function period(Request $request): array
    {
        $date = fn (string $key, string $fallback): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query($key)) && strtotime((string) $request->query($key)) !== false ? (string) $request->query($key) : $fallback;
        $today = LocalDate::today();

        return [$date('from', $today->copy()->startOfYear()->toDateString()), $date('to', $today->toDateString())];
    }
}
