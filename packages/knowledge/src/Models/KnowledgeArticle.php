<?php

namespace Modules\Knowledge\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class KnowledgeArticle extends Model
{
    public const STATUSES = [
        'draft' => 'Bozza',
        'published' => 'Pubblicato',
        'archived' => 'Archiviato',
    ];

    protected $fillable = [
        'space_id',
        'parent_id',
        'title',
        'slug',
        'summary',
        'body',
        'tags',
        'status',
        'is_pinned',
        'views_count',
        'helpful_yes',
        'helpful_no',
        'published_at',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'is_pinned' => 'boolean',
            'views_count' => 'integer',
            'helpful_yes' => 'integer',
            'helpful_no' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    public function space(): BelongsTo
    {
        return $this->belongsTo(KnowledgeSpace::class, 'space_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderByDesc('is_pinned')->orderBy('title');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(KnowledgeRevision::class, 'article_id')->orderByDesc('version_number');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** Renderizza il contenuto Markdown in HTML sicuro (senza tag HTML grezzi né link pericolosi). */
    public function renderedHtml(): string
    {
        return Str::markdown((string) $this->body, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);
    }

    /** @return list<string> */
    public function tagList(): array
    {
        return collect(explode(',', (string) $this->tags))
            ->map(fn (string $tag): string => trim($tag))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    public function createRevision(?User $editor, ?string $note = null): KnowledgeRevision
    {
        $nextVersion = ((int) $this->revisions()->max('version_number')) + 1;

        return $this->revisions()->create([
            'version_number' => $nextVersion,
            'title' => $this->title,
            'body' => $this->body,
            'change_note' => $note,
            'editor_id' => $editor?->id,
            'created_at' => now(),
        ]);
    }
}
