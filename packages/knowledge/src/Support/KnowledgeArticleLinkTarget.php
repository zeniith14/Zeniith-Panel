<?php

namespace Modules\Knowledge\Support;

use App\Contracts\DocumentLinkTarget;
use Modules\Knowledge\Models\KnowledgeArticle;

/** Consente di collegare documenti del core ad articoli Knowledge (es. KB-12 o slug). */
final class KnowledgeArticleLinkTarget implements DocumentLinkTarget
{
    public function key(): string
    {
        return 'knowledge_article';
    }

    public function label(): string
    {
        return 'Articolo Knowledge';
    }

    public function find(string $code): ?int
    {
        $trimmed = trim($code);
        if ($trimmed === '') {
            return null;
        }

        $upper = strtoupper($trimmed);
        if (str_starts_with($upper, 'KB-') && ctype_digit(substr($upper, 3))) {
            return KnowledgeArticle::query()->whereKey((int) substr($upper, 3))->value('id');
        }

        return KnowledgeArticle::query()->where('slug', $trimmed)->value('id');
    }

    public function describe(int $id): ?array
    {
        $article = KnowledgeArticle::query()->find($id);

        if ($article === null) {
            return null;
        }

        return [
            'title' => "KB-{$article->id} — {$article->title}",
            'url' => route('knowledge.articles.show', $article),
            'customer_id' => null,
        ];
    }
}
