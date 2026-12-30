<?php

namespace Modules\Knowledge\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Knowledge\Models\KnowledgeArticle;
use Modules\Knowledge\Models\KnowledgeSpace;

/** Portale pubblico (/kb): espone solo gli spazi con visibilità "public" e articoli "published". */
class PublicKbController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $spaces = KnowledgeSpace::query()
            ->where('visibility', 'public')
            ->with(['articles' => fn ($q) => $q->where('status', 'published')->orderByDesc('is_pinned')->orderBy('title')])
            ->orderBy('name')
            ->get();

        $results = $search !== ''
            ? KnowledgeArticle::query()
                ->with('space')
                ->where('status', 'published')
                ->whereHas('space', fn ($s) => $s->where('visibility', 'public'))
                ->where(function ($inner) use ($search): void {
                    $like = '%'.addcslashes($search, '%_\\').'%';
                    $inner->where('title', 'like', $like)->orWhere('summary', 'like', $like)->orWhere('body', 'like', $like);
                })
                ->limit(30)
                ->get()
            : collect();

        return view('knowledge::public.index', [
            'spaces' => $spaces,
            'search' => $search,
            'results' => $results,
        ]);
    }

    public function show(string $spaceSlug, string $articleSlug): View
    {
        $space = KnowledgeSpace::query()->where('slug', $spaceSlug)->where('visibility', 'public')->firstOrFail();
        $article = KnowledgeArticle::query()
            ->where('space_id', $space->id)
            ->where('slug', $articleSlug)
            ->where('status', 'published')
            ->with(['children' => fn ($q) => $q->where('status', 'published')->where('space_id', $space->id)])
            ->firstOrFail();

        $article->increment('views_count');

        return view('knowledge::public.show', [
            'space' => $space,
            'article' => $article,
        ]);
    }

    public function feedback(Request $request, string $spaceSlug, string $articleSlug): RedirectResponse
    {
        $space = KnowledgeSpace::query()->where('slug', $spaceSlug)->where('visibility', 'public')->firstOrFail();
        $article = KnowledgeArticle::query()
            ->where('space_id', $space->id)
            ->where('slug', $articleSlug)
            ->where('status', 'published')
            ->firstOrFail();

        $data = $request->validate(['helpful' => ['required', 'boolean']]);
        $article->increment($data['helpful'] ? 'helpful_yes' : 'helpful_no');

        return back()->with('status', 'Grazie per il tuo feedback!');
    }
}
