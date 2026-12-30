<?php

namespace Modules\Surveys\Support;

use Modules\Surveys\Models\Question;
use Modules\Surveys\Models\Survey;

final class Results
{
    /**
     * @return list<array{question: Question, answered: int, counts: array<string, int>, average: float|null, texts: list<string>}>
     */
    public function of(Survey $survey): array
    {
        $answers = $survey->responses()->orderByDesc('id')->limit(5000)->get()->pluck('answers');

        return $survey->questions->map(function (Question $question) use ($answers): array {
            $given = $answers->map(fn (array $row) => $row[$question->id] ?? null)->filter(fn ($value) => filled($value))->values();
            $choices = match ($question->type) {
                'single', 'multiple' => $question->options ?? [],
                'rating' => ['1', '2', '3', '4', '5'],
                default => [],
            };
            $flat = $given->flatten()->map(fn ($value): string => (string) $value)->countBy();

            return [
                'question' => $question,
                'answered' => $given->count(),
                'counts' => collect($choices)->mapWithKeys(fn (string $choice): array => [$choice => (int) $flat->get($choice, 0)])->all(),
                'average' => $question->type === 'rating' && $given->isNotEmpty() ? round($given->avg(), 2) : null,
                'texts' => $question->type === 'text' ? $given->take(100)->all() : [],
            ];
        })->all();
    }
}
