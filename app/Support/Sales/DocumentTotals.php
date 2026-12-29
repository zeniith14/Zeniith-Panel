<?php

namespace App\Support\Sales;

/** Righe e riepiloghi IVA calcolati, pronti da salvare o stampare. */
final readonly class DocumentTotals
{
    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  list<array<string, mixed>>  $summaries
     */
    public function __construct(
        public array $lines,
        public array $summaries,
        public string $net,
        public string $tax,
        public string $gross,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  list<array<string, mixed>>  $summaries
     */
    public static function fromStored(array $lines, array $summaries): self
    {
        $net = $tax = '0.00';
        foreach ($summaries as $summary) {
            $net = bcadd($net, (string) $summary['taxable_total'], 2);
            $tax = bcadd($tax, (string) $summary['tax_total'], 2);
        }

        return new self($lines, $summaries, $net, $tax, bcadd($net, $tax, 2));
    }

    public function isEmpty(): bool
    {
        return $this->lines === [];
    }
}
