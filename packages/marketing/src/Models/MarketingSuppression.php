<?php

namespace Modules\Marketing\Models;

use Illuminate\Database\Eloquent\Model;

/** Indirizzi a cui non si scrive mai, qualunque sia la lista. */
class MarketingSuppression extends Model
{
    protected $fillable = ['email', 'reason'];

    public static function add(string $email, ?string $reason = null): self
    {
        return static::query()->firstOrCreate(['email' => mb_strtolower(trim($email))], ['reason' => $reason]);
    }
}
