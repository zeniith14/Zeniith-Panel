<?php

namespace Modules\Hr\Database\Seeders;

use App\Support\Sequences\SequenceGenerator;
use Illuminate\Database\Seeder;
use Modules\Hr\Models\Department;
use Modules\Hr\Models\Employee;
use Modules\Hr\Support\HrDefaults;

/** Dati dimostrativi inventati per Risorse Umane. */
class HrDemoSeeder extends Seeder
{
    public function run(): void
    {
        HrDefaults::ensureSeeded();

        $tech = Department::query()->firstOrCreate(['code' => 'TEC'], ['name' => 'Area Tecnica', 'description' => 'Installazione e manutenzione']);
        $admin = Department::query()->firstOrCreate(['code' => 'AMM'], ['name' => 'Amministrazione', 'description' => 'Contabilità e personale']);

        if (Employee::query()->exists()) {
            return;
        }

        $seq = app(SequenceGenerator::class);

        $manager = Employee::query()->create([
            'code' => $seq->next('employee'),
            'department_id' => $tech->id,
            'first_name' => 'Lorenzo',
            'last_name' => 'Moretti',
            'email' => 'lorenzo.moretti@azienda-esempio.test',
            'job_title' => 'Responsabile Tecnico',
            'contract_type' => 'permanent',
            'hired_at' => '2022-03-01',
            'weekly_hours' => 40,
            'annual_leave_days' => 26,
            'annual_rol_hours' => 32,
            'status' => 'active',
        ]);

        Employee::query()->create([
            'code' => $seq->next('employee'),
            'department_id' => $admin->id,
            'manager_id' => $manager->id,
            'first_name' => 'Chiara',
            'last_name' => 'Ferri',
            'email' => 'chiara.ferri@azienda-esempio.test',
            'job_title' => 'Addetta Amministrativa',
            'contract_type' => 'permanent',
            'hired_at' => '2024-01-15',
            'weekly_hours' => 40,
            'annual_leave_days' => 26,
            'annual_rol_hours' => 32,
            'status' => 'active',
        ]);
    }
}
