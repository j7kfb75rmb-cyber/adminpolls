@extends('admin.layout')

@section('title', 'Удалённые опросы')

@section('content')
    <div class="page-head">
        <h1>Удалённые опросы</h1>
        <a class="btn btn-secondary" href="{{ route('admin.polls.index') }}">К списку опросов</a>
    </div>

    <div class="card">
        <p class="muted" style="margin-top:0;">Удалённые опросы нельзя восстановить, их ответы и статистика доступны только для просмотра.</p>

        @if ($polls->isEmpty())
            <p class="muted">Удалённых опросов нет.</p>
        @else
            <table>
                <thead>
                <tr>
                    <th>Заголовок</th>
                    <th>Категория</th>
                    <th>Статус на момент удаления</th>
                    <th>Ответов</th>
                    <th>Удалён</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($polls as $poll)
                    <tr>
                        <td>{{ $poll->title }}</td>
                        <td>{{ $poll->category->title }}</td>
                        <td><span class="badge badge-{{ $poll->status->value }}">{{ $poll->status->label() }}</span></td>
                        <td>{{ $poll->responses_count }}</td>
                        <td class="muted">{{ App\Support\Display::dateTime($poll->deleted_at) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>

            {{ $polls->links('admin.pagination') }}
        @endif
    </div>
@endsection