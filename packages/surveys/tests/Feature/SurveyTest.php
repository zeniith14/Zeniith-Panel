<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Surveys\Models\Survey;
use Modules\Surveys\Support\Results;
use Tests\TestCase;

class SurveyTest extends TestCase
{
    use RefreshDatabase;

    public function test_survey_is_built_answered_and_summarised(): void
    {
        $user = User::factory()->create(['role' => 'root']);
        $this->actingAs($user)->post(route('surveys.store'), ['title' => 'Soddisfazione di prova']);
        $survey = Survey::query()->sole();
        $this->put(route('surveys.update', $survey->id), ['title' => $survey->title, 'is_open' => 1])->assertSessionHasErrors('is_open');
        $this->post(route('surveys.questions.store', $survey->id), ['label' => 'Colore', 'type' => 'single', 'options' => 'Solo uno'])->assertSessionHasErrors('options');
        $this->post(route('surveys.questions.store', $survey->id), ['label' => 'Colore', 'type' => 'single', 'options' => "Rosso\nBlu", 'is_required' => 1]);
        $this->post(route('surveys.questions.store', $survey->id), ['label' => 'Voto', 'type' => 'rating', 'is_required' => 1]);
        $this->put(route('surveys.update', $survey->id), ['title' => $survey->title, 'is_open' => 1])->assertSessionHasNoErrors();
        [$color, $vote] = $survey->questions()->get()->all();
        auth()->logout();

        $this->get(route('survey-page.show', $survey->token))->assertOk()->assertSee('Colore');
        $this->post(route('survey-page.store', $survey->token), ['answers' => [$color->id => 'Verde', $vote->id => 4]])->assertSessionHasErrors("answers.{$color->id}");
        $this->post(route('survey-page.store', $survey->token), ['answers' => [$color->id => 'Blu', $vote->id => 4]])->assertSessionHasNoErrors();
        $this->post(route('survey-page.store', $survey->token), ['answers' => [$color->id => 'Blu', $vote->id => 5]]);

        $results = app(Results::class)->of($survey->load('questions'));
        $this->assertSame(['Rosso' => 0, 'Blu' => 2], $results[0]['counts']);
        $this->assertSame(4.5, $results[1]['average']);
        $this->actingAs($user)->get(route('surveys.show', $survey->id))->assertOk()->assertSee('4,50');
        $this->post(route('surveys.questions.store', $survey->id), ['label' => 'Altro', 'type' => 'text'])->assertStatus(422);
    }
}
