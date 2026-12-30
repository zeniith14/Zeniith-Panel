<?php

namespace Modules\Surveys\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Surveys\Models\Survey;

class AnswerController extends Controller
{
    public function show(string $token): View
    {
        return view('surveys::answer', ['survey' => $this->survey($token)]);
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        $survey = $this->survey($token);
        abort_unless($survey->is_open, 404);
        $rules = ['website' => ['prohibited']];
        $names = [];
        foreach ($survey->questions as $question) {
            $rules["answers.{$question->id}"] = $question->rules();
            $names["answers.{$question->id}"] = $question->label;
            if ($question->type === 'multiple') {
                $rules["answers.{$question->id}.*"] = [Rule::in($question->options)];
            }
        }
        $data = $request->validate($rules, [], $names);
        $survey->responses()->create(['answers' => $data['answers'] ?? []]);

        return redirect()->route('survey-page.show', $token)->with(['answered' => true, 'status' => 'Grazie, le risposte sono state registrate.']);
    }

    private function survey(string $token): Survey
    {
        return Survey::query()->with('questions')->where('token', $token)->firstOrFail();
    }
}
