<?php

namespace Modules\Hr\Support;

use App\Contracts\DocumentLinkTarget;
use Modules\Hr\Models\Employee;

final class EmployeeLinkTarget implements DocumentLinkTarget
{
    public function key(): string
    {
        return 'employee';
    }

    public function label(): string
    {
        return 'Dipendente';
    }

    public function find(string $code): ?int
    {
        $code = trim($code);

        return $code === '' ? null : Employee::query()->where('code', $code)->value('id');
    }

    public function describe(int $id): ?array
    {
        $employee = Employee::query()->find($id);

        if ($employee === null) {
            return null;
        }

        return [
            'title' => "{$employee->code} — {$employee->fullName()}",
            'url' => route('hr.employees.show', $employee),
            'customer_id' => null,
        ];
    }
}
