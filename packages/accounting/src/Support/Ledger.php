<?php

namespace Modules\Accounting\Support;

use App\Contracts\AccountingSource;
use App\Models\User;
use App\Support\Sequences\SequenceGenerator;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\Bill;
use Modules\Accounting\Models\Entry;
use Modules\Accounting\Models\Line;

/** Unico posto da cui si scrive in contabilità: partita doppia in pari e periodo aperto. */
final class Ledger
{
    public function __construct(private readonly SequenceGenerator $sequences) {}

    /**
     * Importi positivi in Dare, negativi in Avere: la somma deve essere zero.
     *
     * @param  array{journal: string, entry_date: mixed, description: string, partner?: string|null, source_key?: string|null, reversal_of_id?: int|null}  $header
     * @param  list<array{account_id: int, amount: string}>  $amounts
     */
    public function post(array $header, array $amounts, ?User $user): Entry
    {
        $amounts = array_values(array_filter($amounts, fn (array $row): bool => bccomp($row['amount'], '0', 2) !== 0));
        $sum = array_reduce($amounts, fn (string $total, array $row): string => bcadd($total, $row['amount'], 2), '0');
        if (count($amounts) < 2 || bccomp($sum, '0', 2) !== 0) {
            throw new InvalidArgumentException('La registrazione non è in pari: Dare e Avere devono coincidere.');
        }

        return DB::transaction(function () use ($header, $amounts, $user): Entry {
            $date = Carbon::parse($header['entry_date'])->toDateString();
            $locked = $this->lockedUntil();
            if ($locked !== null && $date <= $locked) {
                throw new InvalidArgumentException('Il periodo è chiuso fino al '.Carbon::parse($locked)->format('d/m/Y').'.');
            }
            $entry = Entry::query()->create([...$header, 'entry_date' => $date, 'number' => $this->sequences->next('journal_entry'), 'created_by_id' => $user?->id]);
            foreach ($amounts as $row) {
                $debit = bccomp($row['amount'], '0', 2) > 0;
                $entry->lines()->create(['account_id' => $row['account_id'], 'debit' => $debit ? $row['amount'] : '0', 'credit' => $debit ? '0' : bcsub('0', $row['amount'], 2)]);
            }

            return $entry;
        }, 3);
    }

    public function lockedUntil(): ?string
    {
        $value = DB::table('accounting_locks')->max('locked_until');

        return $value === null ? null : substr((string) $value, 0, 10);
    }

    public function reverse(Entry $entry, string $date, User $user): Entry
    {
        return DB::transaction(function () use ($entry, $date, $user): Entry {
            $locked = Entry::query()->with('lines')->lockForUpdate()->findOrFail($entry->id);
            if ($locked->reversal_of_id !== null || $locked->reversal()->exists()) {
                throw new InvalidArgumentException('La registrazione è già uno storno o è già stata stornata.');
            }
            if (Bill::query()->where('entry_id', $locked->id)->whereNotNull('payment_entry_id')->exists()) {
                throw new InvalidArgumentException('La fattura è pagata: storna prima il pagamento.');
            }
            $reversal = $this->post(
                ['journal' => $locked->journal, 'entry_date' => $date, 'description' => mb_substr("Storno {$locked->number}: {$locked->description}", 0, 255), 'partner' => $locked->partner, 'reversal_of_id' => $locked->id],
                $locked->lines->map(fn (Line $line): array => ['account_id' => $line->account_id, 'amount' => bcsub((string) $line->credit, (string) $line->debit, 2)])->all(),
                $user,
            );
            // Stornata la fattura o il pagamento, la scheda dell'acquisto si aggiorna.
            Bill::query()->where('entry_id', $locked->id)->get()->each->delete();
            Bill::query()->where('payment_entry_id', $locked->id)->get()->each->update(['payment_entry_id' => null]);

            return $reversal;
        }, 3);
    }

    public function roleAccount(string $role): int
    {
        return Account::query()->where('role', $role)->value('id') ?? throw new InvalidArgumentException("Manca il conto con il ruolo «{$role}».");
    }

    /**
     * Registra vendite e incassi dei moduli che li espongono; ciò che è già
     * registrato si salta, così si può rilanciare quando si vuole.
     *
     * @return array{posted: int, skipped: int}
     */
    public function import(CarbonInterface $from, CarbonInterface $to, User $user): array
    {
        $posted = $skipped = 0;
        $locked = $this->lockedUntil();
        foreach (app()->tagged(AccountingSource::class) as $source) {
            foreach ($source->movements($from, $to) as $movement) {
                if (bccomp($movement['gross'], '0', 2) === 0 || Entry::query()->where('source_key', $movement['key'])->exists()) {
                    continue;
                }
                if ($locked !== null && $movement['date']->toDateString() <= $locked) {
                    $skipped++;

                    continue;
                }
                $sale = $movement['type'] === 'sale';
                $header = [
                    'journal' => $sale ? 'sales' : (($movement['cash'] ?? false) ? 'cash' : 'bank'), 'entry_date' => $movement['date'],
                    'description' => mb_substr(($sale ? 'Fattura ' : 'Incasso fattura ').$movement['reference'], 0, 255),
                    'partner' => mb_substr($movement['partner'], 0, 200), 'source_key' => $movement['key'],
                ];
                $this->post($header, $sale ? [
                    ['account_id' => $this->roleAccount('receivable'), 'amount' => $movement['gross']],
                    ['account_id' => $this->roleAccount('revenue'), 'amount' => bcsub('0', $movement['net'], 2)],
                    ['account_id' => $this->roleAccount('vat_out'), 'amount' => bcsub('0', $movement['tax'], 2)],
                ] : [
                    ['account_id' => $this->roleAccount(($movement['cash'] ?? false) ? 'cash' : 'bank'), 'amount' => $movement['gross']],
                    ['account_id' => $this->roleAccount('receivable'), 'amount' => bcsub('0', $movement['gross'], 2)],
                ], $user);
                $posted++;
            }
        }

        return ['posted' => $posted, 'skipped' => $skipped];
    }

    /**
     * Saldi per conto in un intervallo; 'balance' è Dare meno Avere.
     *
     * @return Collection<int, array{account: Account, debit: string, credit: string, balance: string}>
     */
    public function balances(?string $from, string $to): Collection
    {
        $sums = Line::query()->join('accounting_entries', 'accounting_entries.id', '=', 'accounting_lines.entry_id')
            ->when($from, fn ($query) => $query->whereDate('entry_date', '>=', $from))->whereDate('entry_date', '<=', $to)
            ->groupBy('account_id')->selectRaw('account_id, sum(debit) as debit, sum(credit) as credit')->get()->keyBy('account_id');

        return Account::query()->orderBy('code')->get()->filter(fn (Account $account) => $sums->has($account->id))->map(function (Account $account) use ($sums): array {
            // SQLite somma in virgola mobile: si torna a due decimali.
            $debit = number_format((float) $sums[$account->id]->debit, 2, '.', '');
            $credit = number_format((float) $sums[$account->id]->credit, 2, '.', '');

            return ['account' => $account, 'debit' => $debit, 'credit' => $credit, 'balance' => bcsub($debit, $credit, 2)];
        })->values();
    }
}
