<?php

namespace Modules\Helpdesk\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Modules\Helpdesk\Models\Team;

/**
 * Calcoli in minuti lavorativi: una scadenza di 4 ore data alle 17 di venerdì
 * cade lunedì, non venerdì notte. Senza team si contano tutte le ore.
 */
final readonly class WorkingHours
{
    /** @param list<int> $days Giorni ISO, 1 = lunedì. */
    public function __construct(
        private array $days,
        private string $start,
        private string $end,
        private string $timezone,
    ) {}

    public static function for(?Team $team): self
    {
        $timezone = (string) config('helpdesk.timezone');

        return $team === null
            ? new self([1, 2, 3, 4, 5, 6, 7], '00:00', '24:00', $timezone)
            : new self($team->working_days, $team->work_start, $team->work_end, $timezone);
    }

    public function add(DateTimeInterface $from, int $minutes): CarbonImmutable
    {
        $cursor = $this->local($from);
        $remaining = $minutes * 60;

        // Un orario senza giorni non farebbe mai avanzare il conto.
        if ($this->days === []) {
            return $cursor->addMinutes($minutes)->utc();
        }

        while (true) {
            [$open, $close] = $this->window($cursor);
            $begin = $cursor->max($open);

            if ($begin < $close) {
                $available = $close->getTimestamp() - $begin->getTimestamp();
                if ($remaining <= $available) {
                    return $begin->addSeconds($remaining)->utc();
                }
                $remaining -= $available;
            }

            $cursor = $cursor->startOfDay()->addDay();
        }
    }

    public function minutesBetween(DateTimeInterface $from, DateTimeInterface $to): int
    {
        $cursor = $this->local($from);
        $end = $this->local($to);
        $seconds = 0;

        while ($cursor < $end) {
            [$open, $close] = $this->window($cursor);
            $seconds += max(0, $end->min($close)->getTimestamp() - $cursor->max($open)->getTimestamp());
            $cursor = $cursor->startOfDay()->addDay();
        }

        return intdiv($seconds, 60);
    }

    /**
     * Apertura e chiusura del giorno; coincidono se non si lavora.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function window(CarbonImmutable $day): array
    {
        $open = $day->setTimeFromTimeString($this->start);

        if (! in_array($day->dayOfWeekIso, $this->days, true)) {
            return [$open, $open];
        }

        return [$open, $this->end === '24:00' ? $day->startOfDay()->addDay() : $day->setTimeFromTimeString($this->end)];
    }

    private function local(DateTimeInterface $moment): CarbonImmutable
    {
        return CarbonImmutable::instance($moment)->setTimezone($this->timezone);
    }
}
