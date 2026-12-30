<?php

namespace Modules\CrmPipeline\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Una fase di vendita. Vinta e persa sono fisse, le fasi aperte si configurano. */
class CrmStage extends Model
{
    public const WON = 'won';

    public const LOST = 'lost';

    protected $fillable = ['key', 'name', 'position', 'probability', 'kind'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'probability' => 'integer'];
    }

    /** @param Builder<CrmStage> $query */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }

    /** @param Builder<CrmStage> $query */
    public function scopeOpen(Builder $query): void
    {
        $query->where('kind', 'open');
    }

    public static function firstOpen(): self
    {
        return self::query()->open()->ordered()->firstOrFail();
    }

    /** Chiave stabile e libera a partire dal nome. */
    public static function keyFor(string $name): string
    {
        $base = Str::limit(Str::slug($name, '_') ?: 'fase', 30, '');
        $key = $base;

        for ($n = 2; in_array($key, [self::WON, self::LOST], true) || self::query()->where('key', $key)->exists(); $n++) {
            $key = "{$base}_{$n}";
        }

        return $key;
    }
}
