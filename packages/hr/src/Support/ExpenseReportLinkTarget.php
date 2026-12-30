<?php

namespace Modules\Hr\Support;

use App\Contracts\DocumentLinkTarget;
use Modules\Hr\Models\ExpenseReport;

final class ExpenseReportLinkTarget implements DocumentLinkTarget
{
    public function key(): string
    {
        return 'expense_report';
    }

    public function label(): string
    {
        return 'Nota spese';
    }

    public function find(string $code): ?int
    {
        $code = trim($code);

        return $code === '' ? null : ExpenseReport::query()->where('code', $code)->value('id');
    }

    public function describe(int $id): ?array
    {
        $report = ExpenseReport::query()->find($id);

        if ($report === null) {
            return null;
        }

        return [
            'title' => "{$report->code} — {$report->title}",
            'url' => route('hr.expenses.show', $report),
            'customer_id' => $report->customer_id,
        ];
    }
}
