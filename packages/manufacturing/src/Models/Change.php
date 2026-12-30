<?php

namespace Modules\Manufacturing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una proposta di modifica alla distinta: approvata, diventa la nuova versione. */
class Change extends Model
{
    public const STATUSES = ['open' => 'Da decidere', 'applied' => 'Applicata', 'refused' => 'Rifiutata'];

    protected $table = 'manufacturing_changes';

    protected $fillable = ['bom_id', 'title', 'reason', 'lines', 'operations', 'status', 'requested_by_id', 'decided_by_id', 'decided_at'];

    protected function casts(): array
    {
        return ['lines' => 'array', 'decided_at' => 'datetime'];
    }

    public function bom(): BelongsTo
    {
        return $this->belongsTo(Bom::class);
    }
}
