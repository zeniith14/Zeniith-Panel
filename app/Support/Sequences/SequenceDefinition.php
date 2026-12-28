<?php

namespace App\Support\Sequences;

use App\Enums\SequenceReset;
use Illuminate\Database\Eloquent\Model;

/** Una numerazione dichiarata dal core o da un plugin, con i valori di partenza. */
final readonly class SequenceDefinition
{
    /**
     * @param  class-string<Model>  $model  Record che riceve il codice.
     * @param  string  $column  Colonna del codice, con vincolo di unicità.
     * @param  bool  $isFiscal  I codici assegnati non si cambiano e il progressivo non si sposta.
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $description,
        public string $model,
        public string $column,
        public string $prefix,
        public string $format = '{PREFIX}-{YYYY}-{SEQ}',
        public int $digits = 4,
        public SequenceReset $reset = SequenceReset::Yearly,
        public bool $isFiscal = false,
        public bool $isEditable = true,
    ) {}
}
