<?php

namespace Modules\Knowledge\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\DocumentLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Knowledge\Models\KnowledgeArticle;
use Modules\Knowledge\Models\KnowledgeRevision;
use Modules\Knowledge\Models\KnowledgeSpace;

class KnowledgeController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'space_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(array_keys(KnowledgeArticle::STATUSES))],
            'tag' => ['nullable', 'string', 'max:60'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $search = trim((string) ($filters['q'] ?? ''));
        $tag = trim((string) ($filters['tag'] ?? ''));

        $spaces = KnowledgeSpace::query()->withCount('articles')->orderBy('name')->get();

        $articles = KnowledgeArticle::query()
            ->with(['space:id,name,slug,visibility', 'parent:id,title', 'updater:id,name'])
            ->when($filters['space_id'] ?? null, fn ($q, $id) => $q->where('space_id', $id))
            ->when($filters['status'] ?? null, fn ($q, $st) => $q->where('status', $st))
            ->when($tag !== '', fn ($q) => $q->where('tags', 'like', '%'.addcslashes($tag, '%_\\').'%'))
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(function ($inner) use ($like): void {
                    $inner->where('title', 'like', $like)
                        ->orWhere('summary', 'like', $like)
                        ->orWhere('body', 'like', $like)
                        ->orWhere('tags', 'like', $like);
                });
            })
            ->orderByDesc('is_pinned')
            ->orderByDesc('updated_at')
            ->paginate(20)
            ->withQueryString();

        return view('knowledge::index', [
            'spaces' => $spaces,
            'articles' => $articles,
            'filters' => [
                'space_id' => $filters['space_id'] ?? null,
                'status' => $filters['status'] ?? '',
                'tag' => $tag,
                'q' => $search,
            ],
            'statuses' => KnowledgeArticle::STATUSES,
            'visibilities' => KnowledgeSpace::VISIBILITIES,
        ]);
    }

    public function storeSpace(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'visibility' => ['required', Rule::in(array_keys(KnowledgeSpace::VISIBILITIES))],
        ]);

        $base = Str::slug($data['name']) ?: 'spazio';
        $slug = $base;
        $i = 2;
        while (KnowledgeSpace::query()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$i}";
            $i++;
        }

        KnowledgeSpace::query()->create([
            'name' => trim($data['name']),
            'slug' => $slug,
            'description' => $data['description'] ?? null,
            'visibility' => $data['visibility'],
            'created_by' => $request->user()->id,
        ]);

        return redirect()->route('knowledge.index')->with('status', 'Spazio Knowledge creato.');
    }

    public function destroySpace(KnowledgeSpace $space): RedirectResponse
    {
        $space->delete();

        return redirect()->route('knowledge.index')->with('status', 'Spazio eliminato.');
    }

    public function create(Request $request): View
    {
        $spaces = KnowledgeSpace::query()->orderBy('name')->get();
        $parents = KnowledgeArticle::query()->orderBy('title')->get(['id', 'space_id', 'title']);

        return view('knowledge::form', [
            'article' => null,
            'spaces' => $spaces,
            'parents' => $parents,
            'defaultSpaceId' => $request->integer('space_id') ?: $spaces->first()?->id,
            'defaultParentId' => $request->integer('parent_id') ?: null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'space_id' => ['required', 'exists:knowledge_spaces,id'],
            'parent_id' => ['nullable', 'exists:knowledge_articles,id'],
            'title' => ['required', 'string', 'max:200'],
            'summary' => ['nullable', 'string', 'max:500'],
            'body' => ['required', 'string', 'max:100000'],
            'tags' => ['nullable', 'string', 'max:500'],
            'is_pinned' => ['nullable', 'boolean'],
            'publish_now' => ['nullable', 'boolean'],
        ]);

        $slug = $this->uniqueArticleSlug((int) $data['space_id'], $data['title']);
        $publish = $request->boolean('publish_now') && $request->user()->can('knowledge.publish');

        $article = KnowledgeArticle::query()->create([
            'space_id' => $data['space_id'],
            'parent_id' => $data['parent_id'] ?? null,
            'title' => trim($data['title']),
            'slug' => $slug,
            'summary' => $data['summary'] ?? null,
            'body' => $data['body'],
            'tags' => $data['tags'] ?? null,
            'is_pinned' => $request->boolean('is_pinned'),
            'status' => $publish ? 'published' : 'draft',
            'published_at' => $publish ? now() : null,
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]);

        $article->createRevision($request->user(), 'Creazione articolo');

        return redirect()->route('knowledge.articles.show', $article)->with('status', 'Articolo creato.');
    }

    public function show(KnowledgeArticle $article): View
    {
        $article->increment('views_count');
        $article->load(['space', 'parent', 'children', 'revisions.editor:id,name', 'creator:id,name', 'updater:id,name']);

        $linkedDocuments = Document::query()
            ->whereIn('id', DocumentLink::query()->where('linkable_type', 'knowledge_article')->where('linkable_id', $article->id)->select('document_id'))
            ->get(['id', 'title', 'number']);

        return view('knowledge::show', [
            'article' => $article,
            'linkedDocuments' => $linkedDocuments,
        ]);
    }

    public function edit(Request $request, KnowledgeArticle $article): View
    {
        $this->ensureMayChangeLivePage($request, $article);

        $spaces = KnowledgeSpace::query()->orderBy('name')->get();
        $parents = KnowledgeArticle::query()->where('id', '!=', $article->id)->orderBy('title')->get(['id', 'space_id', 'title']);

        return view('knowledge::form', [
            'article' => $article,
            'spaces' => $spaces,
            'parents' => $parents,
            'defaultSpaceId' => $article->space_id,
            'defaultParentId' => $article->parent_id,
        ]);
    }

    public function update(Request $request, KnowledgeArticle $article): RedirectResponse
    {
        $data = $request->validate([
            'space_id' => ['required', 'exists:knowledge_spaces,id'],
            'parent_id' => ['nullable', 'exists:knowledge_articles,id'],
            'title' => ['required', 'string', 'max:200'],
            'summary' => ['nullable', 'string', 'max:500'],
            'body' => ['required', 'string', 'max:100000'],
            'tags' => ['nullable', 'string', 'max:500'],
            'is_pinned' => ['nullable', 'boolean'],
            'change_note' => ['nullable', 'string', 'max:255'],
        ]);

        $this->ensureMayChangeLivePage($request, $article, (int) $data['space_id']);

        if (filled($data['parent_id'] ?? null) && $this->wouldCreateCycle($article, (int) $data['parent_id'])) {
            return back()->withErrors(['parent_id' => 'L\'articolo padre selezionato creerebbe un ciclo nella gerarchia.'])->withInput();
        }

        $article->update([
            'space_id' => $data['space_id'],
            'parent_id' => $data['parent_id'] ?? null,
            'title' => trim($data['title']),
            'summary' => $data['summary'] ?? null,
            'body' => $data['body'],
            'tags' => $data['tags'] ?? null,
            'is_pinned' => $request->boolean('is_pinned'),
            'updated_by' => $request->user()->id,
        ]);

        $article->createRevision($request->user(), $data['change_note'] ?? 'Aggiornamento');

        return redirect()->route('knowledge.articles.show', $article)->with('status', 'Articolo aggiornato (nuova revisione salvata).');
    }

    public function publish(Request $request, KnowledgeArticle $article): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(KnowledgeArticle::STATUSES))],
        ]);

        $article->update([
            'status' => $data['status'],
            'published_at' => $data['status'] === 'published' ? ($article->published_at ?? now()) : $article->published_at,
            'updated_by' => $request->user()->id,
        ]);

        return back()->with('status', 'Stato articolo aggiornato: '.KnowledgeArticle::STATUSES[$data['status']].'.');
    }

    public function restoreRevision(Request $request, KnowledgeArticle $article, KnowledgeRevision $revision): RedirectResponse
    {
        abort_unless($revision->article_id === $article->id, 404);
        $this->ensureMayChangeLivePage($request, $article);

        $article->update([
            'title' => $revision->title,
            'body' => $revision->body,
            'updated_by' => $request->user()->id,
        ]);
        $article->createRevision($request->user(), "Ripristinata versione {$revision->version_number}");

        return redirect()->route('knowledge.articles.show', $article)->with('status', "Ripristinata la versione {$revision->version_number}.");
    }

    public function feedback(Request $request, KnowledgeArticle $article): RedirectResponse
    {
        $data = $request->validate(['helpful' => ['required', 'boolean']]);

        $article->increment($data['helpful'] ? 'helpful_yes' : 'helpful_no');

        return back()->with('status', 'Grazie per il feedback!');
    }

    public function destroy(KnowledgeArticle $article): RedirectResponse
    {
        $article->delete();

        return redirect()->route('knowledge.index')->with('status', 'Articolo eliminato.');
    }

    /** Un articolo pubblicato sul portale lo cambia solo chi può pubblicare: la modifica è subito visibile a tutti. */
    private function ensureMayChangeLivePage(Request $request, KnowledgeArticle $article, ?int $targetSpaceId = null): void
    {
        if ($article->status !== 'published' || $request->user()->can('knowledge.publish')) {
            return;
        }

        $isPublic = KnowledgeSpace::query()
            ->whereIn('id', array_filter([$article->space_id, $targetSpaceId]))
            ->where('visibility', 'public')
            ->exists();

        abort_if($isPublic, 403, 'L\'articolo è pubblicato sul portale: per modificarlo serve il permesso di pubblicazione.');
    }

    private function uniqueArticleSlug(int $spaceId, string $title): string
    {
        $base = Str::slug($title) ?: 'articolo';
        $slug = $base;
        $i = 2;
        while (KnowledgeArticle::query()->where('space_id', $spaceId)->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$i}";
            $i++;
        }

        return $slug;
    }

    private function wouldCreateCycle(KnowledgeArticle $article, int $candidateParentId): bool
    {
        $currentId = $candidateParentId;
        $visited = [$article->id];
        while ($currentId !== null) {
            if (in_array($currentId, $visited, true)) {
                return true;
            }
            $visited[] = $currentId;
            $currentId = KnowledgeArticle::query()->whereKey($currentId)->value('parent_id');
        }

        return false;
    }
}
