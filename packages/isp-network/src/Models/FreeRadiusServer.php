<?php

namespace Modules\IspNetwork\Models;

use Database\Factories\FreeRadiusServerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FreeRadiusServer extends Model
{
    /** @use HasFactory<FreeRadiusServerFactory> */
    use HasFactory;

    protected static function newFactory(): \Illuminate\Database\Eloquent\Factories\Factory
    {
        return FreeRadiusServerFactory::new();
    }

    protected $table = 'freeradius_servers';

    protected $fillable = [
        'name',
        'enabled',
        'host',
        'port',
        'database',
        'username',
        'password',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'port' => 'integer',
            'password' => 'encrypted',
        ];
    }
}
