<?php

namespace App\Models;

use Database\Factories\AssetProfileFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AssetProfile extends Model
{
    /** @use HasFactory<AssetProfileFactory> */
    use HasFactory;

    protected $fillable = ['brand', 'model', 'category', 'specs'];

    protected function casts(): array
    {
        return [
            'specs' => 'array',
        ];
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }

    public function getLabelAttribute(): string
    {
        return "{$this->brand} {$this->model}";
    }
}
