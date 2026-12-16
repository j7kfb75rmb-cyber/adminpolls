@extends('admin.layout')

@section('title', 'Статистика')

@php
    $typeLabels = ['single' => 'один вариант', 'multiple' => 'несколько вариантов', 'scale' => 'шкала', 'text' => 'свободный ответ'];
    $answers = fn (int $n) => $n.' '.App\Support\Russian::plural($n, 'ответ', 'ответа', 'ответов');
@endphp

@section('content')
    <div class="page-head">
        <h1>Статистика: {{ $poll->title }}</h1>
        <div>
            <a class="btn btn-secondary" href="{{ route('admin.polls.responses.index', $poll) }}">Ответы</a>
            <a class="btn btn-secondary" href="{{ route('admin.polls.index') }}">К опросам</a>
        </div>
    </div>

    @if ($poll->trashed())
        <div class="notice">Опрос удалён: статистика доступна только для просмотра.</div>
    @endif

    <div class="card" style="margin-bottom:16px;">
        <form method="GET" action="{{ route('admin.polls.stats', $poll) }}" class="filters">
            <div>
                <label for="short_link_id">Короткая ссылка</label>
                <select id="short_link_id" name="short_link_id">
                    <option value="">Все</option>
                    @foreach ($links as $link)
                        <option value="{{ $link->id }}" @selected($filters['short_link_id'] === $link->id)>{{ $link->name }} ({{ $link->code }})</option>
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
            <div style="flex:0;">
                <button type="submit" class="btn">Применить</button>
                <a class="btn btn-secondary" href="{{ route('admin.polls.stats', $poll) }}">Сбросить</a>
            </div>
        </form>
        <p class="muted" style="margin-bottom:0;">
            Прохождений в статистике: <strong>{{ $stats['poll']['responses_count'] }}</strong>. Исключённые прохождения не учитываются.
        </p>
    </div>

    @foreach ($stats['questions'] as $q)
        <div class="card" style="margin-bottom:16px;">
            <h3 style="margin-top:0;">
                {{ $q['position'] }}. {{ $q['text'] }}
                <span class="muted">({{ $typeLabels[$q['type']] }}) — ответили {{ $q['answered'] }}</span>
            </h3>

            @if (in_array($q['type'], ['single', 'multiple'], true))
                <ul>
                    @foreach ($q['options'] as $o)
                        <li>{{ $o['text'] }} — {{ $answers($o['count']) }} ({{ $o['percent'] }} %)</li>
                    @endforeach
                </ul>
                @if ($q['type'] === 'multiple')
                    <p class="muted">Процент считается от числа ответивших на этот вопрос; сумма может превышать 100 %, так как можно выбрать несколько вариантов.</p>
                @endif
            @elseif ($q['type'] === 'scale')
                <ul>
                    @foreach ($q['distribution'] as $value => $count)
                        <li>{{ $value }} — {{ $answers($count) }}</li>
                    @endforeach
                </ul>
                <p>
                    Среднее: <strong>{{ $q['average'] === null ? '—' : number_format($q['average'], 2, ',', ' ') }}</strong>,
                    медиана: <strong>{{ $q['median'] === null ? '—' : str_replace('.', ',', (string) $q['median']) }}</strong>
                </p>
            @else
                <p>Всего {{ $answers($q['answered']) }}. Последние 10:</p>
                <ul>
                    @forelse ($q['answers'] as $text)
                        <li>{{ $text }}</li>
                    @empty
                        <li class="muted">Ответов пока нет.</li>
                    @endforelse
                </ul>
            @endif

            @unless ($q['is_required'])
                <p class="muted" style="margin-bottom:0;">Пропусков: {{ $q['skipped'] }}</p>
            @endunless
        </div>
    @endforeach
@endsection