<?php

namespace Modules\Recruitment\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Recruitment\Models\JobPosition;

/** Pagina pubblica "Lavora con noi": solo le posizioni pubblicate. */
class CareersController extends Controller
{
    public function index(): View
    {
        return view('recruitment::careers.index', ['positions' => JobPosition::query()->where('is_published', true)->orderBy('title')->get()]);
    }

    public function show(string $slug): View
    {
        return view('recruitment::careers.show', ['position' => $this->published($slug)]);
    }

    public function apply(Request $request, string $slug): RedirectResponse
    {
        $position = $this->published($slug);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:60'],
            'message' => ['nullable', 'string', 'max:3000'],
            'cv' => ['nullable', 'file', 'mimes:pdf,doc,docx,odt', 'max:5120'],
            'consent' => ['accepted'],
            // Campo invisibile: lo compilano solo i programmi automatici.
            'website' => ['prohibited'],
        ], ['consent.accepted' => 'Serve il consenso al trattamento dei dati per candidarsi.']);

        $file = $request->file('cv');
        $disk = (string) config('documents.disk', 'local');
        $position->applications()->create([
            'name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'] ?? null, 'message' => $data['message'] ?? null,
            'cv_disk' => $file ? $disk : null,
            'cv_path' => $file?->store("recruitment/{$position->id}", $disk) ?: null,
            'cv_name' => $file?->getClientOriginalName(),
        ]);

        return back()->with('status', 'Candidatura ricevuta, grazie.');
    }

    private function published(string $slug): JobPosition
    {
        return JobPosition::query()->where('slug', $slug)->where('is_published', true)->firstOrFail();
    }
}
