<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Poll;
use App\Services\StatsService;
use Illuminate\Http\JsonResponse;

class PollStatsController extends Controller
{
    public function show(string $poll, StatsService $stats): JsonResponse
    {
        $model = Poll::find($poll);   // удалённые опросы не находятся → 404

        if ($model === null) {
            return response()->json(['message' => 'Poll not found.'], 404);
        }

        $data = $stats->forPoll($model);

        return response()->json([
            'poll' => $data['poll'],
            'questions' => array_map(fn (array $q) => $this->shape($q), $data['questions']),
        ]);
    }

    /** Фиксированная структура ответа: имена полей и типы значений. */
    private function shape(array $q): array
    {
        $base = ['id' => $q['id'], 'type' => $q['type'], 'text' => $q['text'], 'answered' => $q['answered']];

        return match ($q['type']) {
            'single', 'multiple' => $base + ['options' => $q['options']],
            'scale' => $base + [
                'average' => $q['average'],
                'median' => $q['median'],
                'distribution' => (object) $q['distribution'],
            ],
            default => $base + ['answers' => $q['answers']],
        };
    }
}