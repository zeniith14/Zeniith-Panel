<?php

namespace Modules\Quality\Support;

use App\Contracts\QualityGate;
use Modules\Quality\Models\Check;
use Modules\Quality\Models\Point;

final class Gate implements QualityGate
{
    public function open(string $reference, int $catalogItemId): void
    {
        Point::query()->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('catalog_item_id')->orWhere('catalog_item_id', $catalogItemId))
            ->pluck('id')
            ->each(fn (int $id) => Check::query()->firstOrCreate(['reference' => $reference, 'quality_point_id' => $id]));
    }

    public function blocking(string $reference): ?string
    {
        $pending = Check::query()->where('reference', $reference)->whereNull('result')->count();
        $failed = Check::query()->where('reference', $reference)->where('result', 'fail')->count();

        return match (true) {
            $failed > 0 => "Controlli qualità falliti: {$failed}.",
            $pending > 0 => "Controlli qualità da fare: {$pending}.",
            default => null,
        };
    }
}
