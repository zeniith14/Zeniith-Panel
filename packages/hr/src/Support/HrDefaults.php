<?php

namespace Modules\Hr\Support;

use Modules\Hr\Models\ExpenseCategory;
use Modules\Hr\Models\LeaveType;

/** Assicura che tipi assenza e categorie spese di base esistano sempre. */
final class HrDefaults
{
    public static function ensureSeeded(): void
    {
        if (! LeaveType::query()->exists()) {
            foreach ([
                ['code' => 'ferie', 'name' => 'Ferie', 'unit' => 'days', 'color' => 'brand', 'requires_approval' => true, 'deducts_balance' => true],
                ['code' => 'rol', 'name' => 'ROL / Permesso', 'unit' => 'hours', 'color' => 'warning', 'requires_approval' => true, 'deducts_balance' => true],
                ['code' => 'malattia', 'name' => 'Malattia', 'unit' => 'days', 'color' => 'critical', 'requires_approval' => false, 'deducts_balance' => false],
                ['code' => 'smart', 'name' => 'Smart working', 'unit' => 'days', 'color' => 'success', 'requires_approval' => true, 'deducts_balance' => false],
                ['code' => 'trasferta', 'name' => 'Trasferta', 'unit' => 'days', 'color' => 'ink', 'requires_approval' => true, 'deducts_balance' => false],
            ] as $row) {
                LeaveType::query()->firstOrCreate(['code' => $row['code']], $row);
            }
        }

        if (! ExpenseCategory::query()->exists()) {
            foreach ([
                ['code' => 'viaggio', 'name' => 'Trasferta e Viaggio', 'default_rate' => null],
                ['code' => 'km', 'name' => 'Rimborso chilometrico', 'default_rate' => '0.45'],
                ['code' => 'vitto', 'name' => 'Vitto e Ristorazione', 'default_rate' => null],
                ['code' => 'alloggio', 'name' => 'Alloggio / Hotel', 'default_rate' => null],
                ['code' => 'materiale', 'name' => 'Materiale ufficio / tecnico', 'default_rate' => null],
                ['code' => 'altro', 'name' => 'Altre spese', 'default_rate' => null],
            ] as $row) {
                ExpenseCategory::query()->firstOrCreate(['code' => $row['code']], $row);
            }
        }
    }
}
