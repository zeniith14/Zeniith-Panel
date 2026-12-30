<?php

namespace Modules\Knowledge\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KnowledgeSpace extends Model
{
    public const VISIBILITIES = [
        'internal' => 'Solo team interno',
        'public' => 'Pubblico (consultabile su /kb)',
    ];

    protected $fillable = ['name', 'slug', 'description', 'visibility', 'created_by'];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function articles(): HasMany
    {
        return $this->hasMany(KnowledgeArticle::class, 'space_id');
    }

    public function isPublic(): bool
    {
        return $this->visibility === 'public';
    }
}
