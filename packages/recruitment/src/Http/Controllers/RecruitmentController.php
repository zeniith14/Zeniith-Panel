<?php

namespace Modules\Recruitment\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Recruitment\Models\JobApplication;
use Modules\Recruitment\Models\JobPosition;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RecruitmentController extends Controller
{
    public function index(Request $request): View
    {
        $positionId = $request->integer('position') ?: null;

        return view('recruitment::index', [
            'positions' => JobPosition::query()->withCount('applications')->latest()->orderByDesc('id')->get(),
            'applications' => JobApplication::query()->with(['position:id,title', 'referrer:id,name'])->when($positionId, fn ($query) => $query->where('job_position_id', $positionId))->latest()->orderByDesc('id')->limit(200)->get()->groupBy('stage'),
            'positionId' => $positionId,
        ]);
    }

    /** Un collega segnala qualcuno: vede solo le proprie segnalazioni e a che punto sono. */
    public function referrals(Request $request): View
    {
        return view('recruitment::referrals', [
            'positions' => JobPosition::query()->where('is_published', true)->orderBy('title')->get(['id', 'title']),
            'applications' => JobApplication::query()->with('position:id,title')->where('referrer_id', $request->user()->id)->latest()->orderByDesc('id')->get(),
        ]);
    }

    public function refer(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'job_position_id' => ['required', Rule::exists('job_positions', 'id')->where('is_published', true)],
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255'],
            'message' => ['nullable', 'string', 'max:3000'],
            'consent' => ['accepted'],
        ], ['consent.accepted' => 'Conferma che la persona ti ha dato il permesso di segnalarla.']);
        JobApplication::query()->create(collect($data)->except('consent')->all() + ['referrer_id' => $request->user()->id, 'stage' => 'new']);

        return back()->with('status', 'Segnalazione inviata.');
    }

    public function savePosition(Request $request, ?JobPosition $jobPosition = null): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'location' => ['nullable', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:20000'],
        ]) + ['is_published' => $request->boolean('is_published')];

        if ($jobPosition?->exists) {
            $jobPosition->update($data);
        } else {
            $slug = Str::slug($data['title']) ?: 'posizione';
            JobPosition::query()->create($data + ['slug' => JobPosition::query()->where('slug', $slug)->exists() ? $slug.'-'.Str::lower(Str::random(6)) : $slug]);
        }

        return back()->with('status', 'Posizione salvata.');
    }

    public function update(Request $request, JobApplication $jobApplication): RedirectResponse
    {
        $jobApplication->update($request->validate([
            'stage' => ['required', Rule::in(array_keys(JobApplication::STAGES))],
            'rating' => ['required', 'integer', 'min:0', 'max:3'],
            'notes' => ['nullable', 'string', 'max:10000'],
        ]));

        return back()->with('status', 'Candidatura aggiornata.');
    }

    public function cv(JobApplication $jobApplication): StreamedResponse
    {
        abort_unless($jobApplication->cv_path !== null && Storage::disk($jobApplication->cv_disk)->exists($jobApplication->cv_path), 404);

        return Storage::disk($jobApplication->cv_disk)->download($jobApplication->cv_path, $jobApplication->cv_name);
    }

    /** Il diritto alla cancellazione dei candidati: via la scheda e il curriculum. */
    public function destroy(JobApplication $jobApplication): RedirectResponse
    {
        if ($jobApplication->cv_path !== null) {
            Storage::disk($jobApplication->cv_disk)->delete($jobApplication->cv_path);
        }
        $jobApplication->delete();

        return back()->with('status', 'Candidatura eliminata.');
    }
}
