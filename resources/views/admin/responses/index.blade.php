@extends('admin.layout')

@section('title', 'Ответы')

@section('content')
    <div class="page-head">
        <h1>Ответы: {{ $poll->title }}</h1>
        <div>
            <a class="btn btn-secondary" href="{{ route('admin.polls.stats', $poll) }}">Статистика</a>
            @can('export', App\Models\Response::class)
                <a class="btn" href="{{ route('admin.polls.responses.export', array_merge(['poll' => $poll->id], request()->except('page'))) }}">Экспорт CSV</a>
            @endcan
        </div>
    </div>

    @if ($poll->trashed())
        <div class="notice">Опрос удалён: ответы доступны только для просмотра.</div>
    @endif

    <div class="card">
        <form method="GET" action="{{ route('admin.polls.responses.index', $poll) }}" class="filters">
            <div>
                <label for="short_link_id">Короткая ссылка</label>
                <select id="short_link_id" name="short_link_id">
                    <option value="">Все</option>
                    @foreach ($links as $link)
                        <option value="{{ $link->id }}" @selected($filters['short_link_id'] === $link->id)>
                            {{ $link->name }} ({{ $link->code }}){{ $link->trashed() ? ' — удалена' : '' }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="date_from">С даты</label>
                <input type="date" id="date_from" name="date_from" value="{{ $filters['date_from'] }}">
            </div>
            <div>
                <label for="date_to">По дату</label>
                <input type="date" id="date_to" name="date_to" value="{{ $filters['date_to'] }}">
            </div>
            <div>
                <label class="checkbox-label"><input type="checkbox" name="suspicious" value="1" @checked($filters['suspicious'])> Только подозрительные</label>
            </div>
            <div style="flex:0;">
                <button type="submit" class="btn">Применить</button>
                <a class="btn btn-secondary" href="{{ route('admin.polls.responses.index', $poll) }}">Сбросить</a>
            </div>
        </form>
        @error('date_to') <div class="field-error">{{ $message }}</div> @enderror

        @if ($responses->isEmpty())
            <p class="muted">Ответов не найдено.</p>
        @else
            <table>
                <thead>
                <tr><th>Дата (МСК)</th><th>Ссылка</th><th>IP</th><th>Длительность</th><th>Ответы</th><th></th></tr>
                </thead>
                <tbody>
                @foreach ($responses as $response)
                    <tr>
                        <td>{{ App\Support\Display::dateTime($response->submitted_at) }}</td>
                        <td>
                            @if ($response->shortLink)
                                {{ $response->shortLink->name }} (<code>{{ $response->shortLink->code }}</code>)
                                @if ($response->shortLink->trashed()) <span class="muted">ссылка удалена</span> @endif
                            @else
                                <span class="muted">ссылка удалена</span>
                            @endif
                        </td>
                        <td>{{ $response->ip }}</td>
                        <td>
                            {{ sprintf('%02d:%02d', intdiv($response->duration_seconds, 60), $response->duration_seconds % 60) }}
                            @if ($response->is_suspicious) <span class="badge badge-closed">подозрительное</span> @endif
                            @if ($response->is_excluded) <span class="badge badge-draft">исключено</span> @endif
                        </td>
                        <td>
                            <details>
                                <summary>Показать</summary>
                                <div class="muted">User-Agent: {{ $response->user_agent }}</div>
                                <ol>
                                    @foreach ($response->answers as $answer)
                                        <li><strong>{{ $answer->question_text }}</strong>: {{ $answer->displayValue() }}</li>
                                    @endforeach
                                </ol>
                            </details>
                        </td>
                        <td>
                            @can('exclude', $response)
                                @unless ($poll->trashed())
                                    <form method="POST" action="{{ route('admin.responses.exclude', $response) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-secondary btn-sm">{{ $response->is_excluded ? 'Вернуть' : 'Исключить' }}</button>
                                    </form>
                                @endunless
                            @endcan
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>

            {{ $responses->links('admin.pagination') }}
        @endif
    </div>
@endsection