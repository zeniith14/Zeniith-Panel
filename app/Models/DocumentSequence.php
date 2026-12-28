<?php

namespace App\Models;

use App\Enums\SequenceReset;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** Formato e contatore di una numerazione. I numeri li assegna SequenceGenerator. */
class DocumentSequence extends Model
{
    protected $fillable = ['entity_type', 'prefix', 'pattern', 'padding', 'reset_policy', 'next_number', 'last_reset_year', 'last_reset_month', 'is_editable', 'last_code', 'last_used_at'];

    protected function casts(): array
    {
        return [
            'padding' => 'integer',
            'reset_policy' => SequenceReset::class,
            'next_number' => 'integer',
            'last_reset_year' => 'integer',
            'last_reset_month' => 'integer',
            'is_editable' => 'boolean',
            'last_used_at' => 'datetime',
        ];
    }

    /** La data nel fuso orario in cui si contano anni e mesi. */
    public static function localTime(?CarbonInterface $at = null): CarbonInterface
    {
        return Carbon::instance($at ?? now())->setTimezone(config('sequences.timezone'));
    }

    /**
     * Le colonne da salvare perché il contatore risulti del periodo in corso.
     *
     * @return array{last_reset_year: int|null, last_reset_month: int|null}
     */
    public static function periodColumns(SequenceReset $reset): array
    {
        $today = self::localTime();

        return [
            'last_reset_year' => $reset === SequenceReset::Never ? null : $today->year,
            'last_reset_month' => $reset === SequenceReset::Monthly ? $today->month : null,
        ];
    }

    private function isInCurrentPeriod(): bool
    {
        $today = self::localTime();

        return match ($this->reset_policy) {
            SequenceReset::Never => true,
            SequenceReset::Yearly => $this->last_reset_year === $today->year,
            SequenceReset::Monthly => $this->last_reset_year === $today->year && $this->last_reset_month === $today->month,
        };
    }

    /** Il progressivo da cui si riparte ora: 1 se nel frattempo è cambiato il periodo. */
    public function upcomingNumber(): int
    {
        return $this->isInCurrentPeriod() ? $this->next_number : 1;
    }

    /** Vero se nel periodo in corso è già stato assegnato almeno un codice. */
    public function isUsedInCurrentPeriod(): bool
    {
        return $this->last_used_at !== null
            && $this->reset_policy->period(self::localTime($this->last_used_at)) === $this->reset_policy->period(self::localTime());
    }

    public function codeFor(int $number): string
    {
        $today = self::localTime();

        return strtr($this->pattern, [
            '{PREFIX}' => $this->prefix,
            '{YYYY}' => $today->format('Y'),
            '{YY}' => $today->format('y'),
            '{MM}' => $today->format('m'),
            '{SEQ}' => str_pad((string) $number, $this->padding, '0', STR_PAD_LEFT),
        ]);
    }
}
