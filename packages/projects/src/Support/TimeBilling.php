<?php

namespace Modules\Projects\Support;

use App\Contracts\InvoiceDrafter;
use App\Support\Sales\LineBuilder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Projects\Models\Project;
use Modules\Projects\Models\TimeEntry;

/** Le ore da fatturare diventano una bozza di fattura, una volta sola. */
final class TimeBilling
{
    public function __construct(private readonly LineBuilder $lines) {}

    public function invoice(Project $project): int
    {
        if (! app()->bound(InvoiceDrafter::class)) {
            throw new InvalidArgumentException('Accendi il plugin di fatturazione per creare le fatture.');
        }

        return DB::transaction(function () use ($project): int {
            $project = Project::query()->lockForUpdate()->findOrFail($project->id);

            if ($project->customer === null || $project->hourly_rate === null || (float) $project->hourly_rate <= 0) {
                throw new InvalidArgumentException('Per fatturare le ore servono il cliente e il prezzo orario del progetto.');
            }

            $entries = TimeEntry::query()->where('project_id', $project->id)->where('billable', true)->whereNull('invoice_id')
                ->with('task:id,title')->lockForUpdate()->get();

            if ($entries->isEmpty()) {
                throw new InvalidArgumentException('Non ci sono ore da fatturare.');
            }

            // Una riga per attività.
            $lines = $entries->groupBy(fn (TimeEntry $entry): string => $entry->task?->title ?? 'Attività varie')
                ->map(fn ($group, string $title): array => [
                    'description' => "{$project->number} {$project->name}: {$title}",
                    'quantity' => $group->reduce(fn (string $sum, TimeEntry $entry): string => bcadd($sum, (string) $entry->hours, 2), '0'),
                    'unit' => 'ore',
                    'unit_price' => (string) $project->hourly_rate,
                ])->values()->all();

            $invoiceId = app(InvoiceDrafter::class)->draft(
                $project->customer, "Ore del progetto {$project->number}", $this->lines->build($lines, $project->customer), null,
            );
            TimeEntry::query()->whereKey($entries->modelKeys())->update(['invoice_id' => $invoiceId]);

            return $invoiceId;
        }, 3);
    }

    /** Se la bozza è stata eliminata, le sue ore tornano da fatturare. */
    public function releaseDeletedInvoices(): void
    {
        if (! app()->bound(InvoiceDrafter::class)) {
            return;
        }

        $drafter = app(InvoiceDrafter::class);
        TimeEntry::query()->whereNotNull('invoice_id')->distinct()->pluck('invoice_id')
            ->filter(fn (int $id): bool => $drafter->label($id) === null)
            ->whenNotEmpty(fn ($gone) => TimeEntry::query()->whereIn('invoice_id', $gone->all())->update(['invoice_id' => null]));
    }
}
