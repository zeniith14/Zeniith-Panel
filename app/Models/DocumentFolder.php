<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class DocumentFolder extends Model
{
    protected $fillable = ['parent_id', 'name'];

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /** @return Collection<int, string> Percorso completo per id, in ordine alfabetico. */
    public static function paths(): Collection
    {
        $folders = self::query()->get()->keyBy('id');

        return $folders->map(function (self $folder) use ($folders): string {
            $names = [];
            for ($node = $folder, $seen = []; $node !== null && ! isset($seen[$node->id]); $node = $folders->get($node->parent_id)) {
                $seen[$node->id] = true;
                array_unshift($names, $node->name);
            }

            return implode(' / ', $names);
        })->sort();
    }

    /** Vero se $candidate è questa cartella o una sua discendente. */
    public function contains(?int $candidate): bool
    {
        for ($seen = []; $candidate !== null && ! isset($seen[$candidate]); $candidate = self::query()->whereKey($candidate)->value('parent_id')) {
            if ($candidate === $this->id) {
                return true;
            }
            $seen[$candidate] = true;
        }

        return false;
    }
}
