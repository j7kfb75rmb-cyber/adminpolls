@extends('admin.layout')

@section('title', 'Журнал действий')

@section('content')
    <div class="page-head"><h1>Журнал действий</h1></div>

    <div class="card">
        <form method="GET" action="{{ route('admin.audit.index') }}" class="filters">
            <div>
                <label for="user_id">Пользователь</label>
                <select id="user_id" name="user_id">
                    <option value="">Все</option>
                    @foreach ($users as $user)
                        <option value="{{ $user->id }}" @selected($filters['user_id'] === $user->id)>{{ $user->login }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="entity_type">Сущность</label>
                <select id="entity_type" name="entity_type">
                    <option value="">Все</option>
                    @foreach ($types as $type)
                        <option value="{{ $type }}" @selected($filters['entity_type'] === $type)>{{ $type }}</option>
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
                <a class="btn btn-secondary" href="{{ route('admin.audit.index') }}">Сбросить</a>
            </div>
        </form>

        @if ($logs->isEmpty())
            <p class="muted">Записей нет.</p>
        @else
            <table>
                <thead>
                <tr><th>Время (МСК)</th><th>Пользователь</th><th>IP</th><th>Действие</th><th>Сущность</th><th>Было</th><th>Стало</th></tr>
                </thead>
                <tbody>
                @foreach ($logs as $log)
                    <tr>
                        <td>{{ App\Support\Display::dateTime($log->created_at) }}</td>
                        <td>{{ $log->user_login }}</td>
                        <td>{{ $log->ip }}</td>
                        <td>{{ $log->action }}</td>
                        <td>{{ $log->entity_type }} #{{ $log->entity_id }}</td>
                        <td><pre style="margin:0;white-space:pre-wrap;">{{ $log->old_values ? json_encode($log->old_values, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) : '—' }}</pre></td>
                        <td><pre style="margin:0;white-space:pre-wrap;">{{ $log->new_values ? json_encode($log->new_values, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) : '—' }}</pre></td>
                    </tr>
                @endforeach
                </tbody>
            </table>

            {{ $logs->links('admin.pagination') }}
        @endif
    </div>
@endsection