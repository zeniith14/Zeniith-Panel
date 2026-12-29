<?php

namespace App\Models\Concerns;

use App\Models\DocumentLine;
use App\Models\DocumentTaxSummary;
use App\Support\Sales\DocumentTotals;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use LogicException;

trait HasDocumentLines
{
    protected static function bootHasDocumentLines(): void
    {
        static::deleted(function (self $record): void {
            $record->lines()->delete();
            $record->taxSummaries()->delete();
        });
    }

    /** Vero se le righe non si possono più cambiare (es. fattura emessa). */
    public function linesAreLocked(): bool
    {
        return false;
    }

    public function lines(): MorphMany
    {
        return $this->morphMany(DocumentLine::class, 'lineable')->orderBy('position');
    }

    public function taxSummaries(): MorphMany
    {
        return $this->morphMany(DocumentTaxSummary::class, 'lineable')->orderByDesc('tax_rate');
    }

    /** Sostituisce righe e riepiloghi con quelli calcolati. Va chiamato dentro una transazione. */
    public function saveTotals(DocumentTotals $totals): void
    {
        if ($this->linesAreLocked()) {
            throw new LogicException('Le righe di questo documento non si possono più cambiare.');
        }

        $this->lines()->delete();
        $this->taxSummaries()->delete();
        $this->lines()->createMany($totals->lines);
        $this->taxSummaries()->createMany($totals->summaries);
    }

    /** I totali salvati, senza ricalcolarli. */
    public function storedTotals(): DocumentTotals
    {
        return DocumentTotals::fromStored(
            $this->lines()->get()->map(fn (DocumentLine $line): array => $line->only($line->getFillable()))->all(),
            $this->taxSummaries()->get()->map(fn (DocumentTaxSummary $summary): array => $summary->only($summary->getFillable()))->all(),
        );
    }
}
