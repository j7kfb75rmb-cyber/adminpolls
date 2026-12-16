<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ResponseFilterRequest;
use App\Models\Poll;
use App\Models\Response;
use App\Models\ShortLink;
use App\Services\ResponseFilter;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ResponseController extends Controller
{
    public function __construct(private readonly ResponseFilter $filter)
    {
    }

    public function index(ResponseFilterRequest $request, Poll $poll): View
    {
        $filters = $request->filters();

        $responses = $this->filter
            ->apply(Response::query()->where('poll_id', $poll->id), $filters)
            ->with(['shortLink', 'answers.selectedOptions'])     // без N+1
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.responses.index', [
            'poll' => $poll,
            'responses' => $responses,
            'filters' => $filters,
            'links' => ShortLink::withTrashed()->where('poll_id', $poll->id)->orderBy('name')->get(),
        ]);
    }

    public function toggleExclude(Response $response): RedirectResponse
    {
        Gate::authorize('exclude', $response);

        abort_if($response->poll->trashed(), 403, 'Опрос удалён: ответы доступны только для просмотра.');

        $response->is_excluded = ! $response->is_excluded;   // вне fillable: только это действие
        $response->save();

        return back()->with('success', $response->is_excluded
            ? 'Прохождение исключено из статистики.'
            : 'Отметка «исключено» снята.');
    }

    /** CSV потоком и порциями по 500 строк: работает на 50 000 прохождений при memory_limit = 128M. */
    public function export(ResponseFilterRequest $request, Poll $poll): StreamedResponse
    {
        Gate::authorize('export', Response::class);

        $filters = $request->filters();
        $questions = $poll->questions()->get();

        return response()->streamDownload(function () use ($poll, $filters, $questions) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");   // BOM для Excel

            $header = array_merge(
                ['ID', 'Дата (МСК)', 'Ссылка', 'Код ссылки', 'IP', 'User-Agent', 'Длительность', 'Подозрительное', 'Исключено'],
                $questions->pluck('text')->all()
            );
            $this->writeRow($out, $header);

            $this->filter
                ->apply(Response::query()->where('poll_id', $poll->id), $filters)
                ->with(['shortLink', 'answers.selectedOptions'])
                ->chunkById(500, function ($chunk) use ($out, $questions) {
                    foreach ($chunk as $response) {
                        $answers = $response->answers->keyBy('question_id');
                        $row = [
                            $response->id,
                            Display::dateTime($response->submitted_at),
                            $response->shortLink?->name ?? 'ссылка удалена',
                            $response->shortLink?->code ?? '',
                            $response->ip,
                            $response->user_agent ?? '',
                            sprintf('%02d:%02d', intdiv($response->duration_seconds, 60), $response->duration_seconds % 60),
                            $response->is_suspicious ? 'да' : 'нет',
                            $response->is_excluded ? 'да' : 'нет',
                        ];

                        foreach ($questions as $question) {
                            $row[] = $answers->get($question->id)?->displayValue('') ?? '';
                        }

                        $this->writeRow($out, $row);
                    }

                    flush();
                });

            fclose($out);
        }, "poll-{$poll->id}-responses.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function writeRow($out, array $row): void
    {
        // защита от CSV-инъекций: ячейка не должна начинаться с = + - @
        $row = array_map(function ($cell) {
            $cell = (string) $cell;

            return preg_match('/^[=+\-@\t\r]/', $cell) ? "'".$cell : $cell;
        }, $row);

        fputcsv($out, $row, ';', '"', '');
    }
}