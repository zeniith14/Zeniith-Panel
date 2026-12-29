<?php

namespace App\Http\Controllers;

use App\Models\DocumentFolder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DocumentFolderController extends Controller
{
    public function index(): View
    {
        return view('documents.folders', [
            'paths' => DocumentFolder::paths(),
            'folders' => DocumentFolder::query()->withCount(['documents', 'children'])->get()->keyBy('id'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        DocumentFolder::query()->create($this->data($request, null));

        return back()->with('status', 'Cartella creata.');
    }

    public function update(Request $request, DocumentFolder $folder): RedirectResponse
    {
        $data = $this->data($request, $folder);

        if ($folder->contains($data['parent_id'])) {
            return back()->withErrors(['parent_id' => 'Una cartella non può stare dentro se stessa.']);
        }

        $folder->update($data);

        return back()->with('status', 'Cartella salvata.');
    }

    public function destroy(DocumentFolder $folder): RedirectResponse
    {
        if ($folder->children()->exists() || $folder->documents()->exists()) {
            return back()->withErrors(['folder' => 'Si eliminano solo le cartelle vuote.']);
        }

        $folder->delete();

        return back()->with('status', 'Cartella eliminata.');
    }

    /** @return array{name: string, parent_id: int|null} */
    private function data(Request $request, ?DocumentFolder $folder): array
    {
        $parent = $request->input('parent_id') ?: null;
        $data = $request->validate([
            'parent_id' => ['nullable', 'exists:document_folders,id'],
            // Due cartelle nello stesso posto non hanno lo stesso nome.
            'name' => ['required', 'string', 'max:100', Rule::unique('document_folders', 'name')
                ->where(fn ($query) => $parent === null ? $query->whereNull('parent_id') : $query->where('parent_id', $parent))
                ->ignore($folder?->id)],
        ]);

        return ['name' => $data['name'], 'parent_id' => isset($data['parent_id']) ? (int) $data['parent_id'] : null];
    }
}
