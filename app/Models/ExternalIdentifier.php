<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Come un record del pannello si chiama in un altro programma. Il core non sa
 * quali programmi esistono: li usa il plugin che si occupa di ciascuno.
 */
class ExternalIdentifier extends Model
{
    protected $fillable = ['provider', 'entity_type', 'entity_id', 'external_code', 'data', 'synced_at', 'removed_at'];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'synced_at' => 'datetime',
            'removed_at' => 'datetime',
        ];
    }

    public function entity(): MorphTo
    {
        return $this->morphTo('entity');
    }
}
