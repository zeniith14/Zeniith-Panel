<?php

namespace Modules\Maintenance\Console;

use App\Support\LocalDate;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Maintenance\Models\Equipment;
use Modules\Maintenance\Models\MaintenanceRequest;

class PlanPreventive extends Command
{
    protected $signature = 'maintenance:preventive';

    protected $description = 'Apre le richieste di manutenzione preventiva in scadenza.';

    public function handle(): int
    {
        $due = Equipment::query()->where('is_active', true)->whereNotNull('period_days')->whereNotNull('next_on')
            ->where('next_on', '<=', LocalDate::today())->pluck('id');
        $created = 0;

        foreach ($due as $id) {
            $created += DB::transaction(function () use ($id): int {
                $equipment = Equipment::query()->lockForUpdate()->find($id);
                if ($equipment === null || $equipment->next_on === null || $equipment->next_on->gt(LocalDate::today())) {
                    return 0;
                }
                $scheduled = $equipment->next_on->copy();
                // La prossima data è sempre nel futuro: dopo un fermo non si accumulano richieste arretrate.
                $next = $scheduled->copy();
                do {
                    $next->addDays($equipment->period_days);
                } while ($next->lte(LocalDate::today()));
                $equipment->update(['next_on' => $next]);

                if (MaintenanceRequest::query()->where('equipment_id', $equipment->id)->where('kind', 'preventive')->whereNotIn('stage', MaintenanceRequest::CLOSED)->exists()) {
                    return 0;
                }
                MaintenanceRequest::query()->create([
                    'equipment_id' => $equipment->id, 'title' => mb_substr("Manutenzione periodica: {$equipment->name}", 0, 200),
                    'kind' => 'preventive', 'stage' => 'new', 'assignee_id' => $equipment->owner_id, 'scheduled_on' => $scheduled,
                ]);

                return 1;
            });
        }

        $this->info("Richieste aperte: {$created}");

        return self::SUCCESS;
    }
}
