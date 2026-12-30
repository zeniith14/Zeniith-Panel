<?php

namespace Modules\Surveys\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Surveys\Models\Question;
use Modules\Surveys\Models\Survey;
use Modules\Surveys\Support\Results;

class SurveyController extends Controller
{
    public function index(): View
    {
        return view('surveys::index', ['surveys' => Survey::query()->withCount('responses')->latest()->orderByDesc('id')->paginate(25)]);
    }

    public function show(Survey $survey, Results $results): View
    {
        return view('surveys::show', ['survey' => $survey->load('questions')->loadCount('responses'), 'results' => $results->of($survey)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $survey = Survey::query()->create($this->validated($request) + ['token' => Str::random(48), 'is_open' => false]);

        return redirect()->route('surveys.show', $survey->id)->with('status', 'Sondaggio creato: aggiungi le domande.');
    }

    public function update(Request $request, Survey $survey): RedirectResponse
    {
        $open = $request->boolean('is_open');
        if ($open && ! $survey->questions()->exists()) {
            return back()->withErrors(['is_open' => 'Aggiungi almeno una domanda prima di aprirlo.']);
        }
        $survey->update($this->validated($request) + ['is_open' => $open]);

        return back()->with('status', 'Sondaggio salvato.');
    }

    public function question(Request $request, Survey $survey): RedirectResponse
    {
        // Le domande si fissano prima delle risposte, altrimenti i risultati non si confrontano.
        abort_if($survey->responses()->exists(), 422, 'Ci sono già risposte: le domande non si cambiano.');
        $data = $request->validate([
            'label' => ['required', 'string', 'max:300'],
            'type' => ['required', Rule::in(array_keys(Question::TYPES))],
            'options' => ['nullable', 'string', 'max:3000'],
        ]);
        $options = collect(preg_split('/\R/', (string) ($data['options'] ?? '')))->map(fn (string $option) => trim($option))->filter()->unique()->values()->all();
        $choice = in_array($data['type'], ['single', 'multiple'], true);
        if ($choice && count($options) < 2) {
            return back()->withInput()->withErrors(['options' => 'Scrivi almeno due opzioni, una per riga.']);
        }
        $survey->questions()->create(['label' => $data['label'], 'type' => $data['type'], 'options' => $choice ? $options : null, 'is_required' => $request->boolean('is_required')]);

        return back()->with('status', 'Domanda aggiunta.');
    }

    public function removeQuestion(Survey $survey, int $question): RedirectResponse
    {
        abort_if($survey->responses()->exists(), 422, 'Ci sono già risposte: le domande non si cambiano.');
        $survey->questions()->findOrFail($question)->delete();

        return back()->with('status', 'Domanda tolta.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate(['title' => ['required', 'string', 'max:150'], 'introduction' => ['nullable', 'string', 'max:3000']]);
    }
}
