@extends('admin.layout')

@section('title', 'Опросы')

@section('content')
    <div class="page-head">
        <h1>Опросы</h1>
        <div>
            <a class="btn btn-secondary" href="{{ route('admin.polls.trashed') }}">Удалённые опросы</a>
            @can('create', App\Models\Poll::class)
                <a class="btn" href="{{ route('admin.polls.create') }}">Создать опрос</a>
            @endcan
        </div>
    </div>

    <div class="card">
        <form method="GET" action="{{ route('admin.polls.index') }}" class="filters">
            <div>
                <label for="search">Поиск по заголовку</label>
                <input type="text" id="search" name="search" value="{{ $filters['search'] }}" maxlength="255">
            </div>
            <div>
                <label for="category_id">Категория</label>
                <select id="category_id" name="category_id">
                    <option value="">Все</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected($filters['category_id'] === $category->id)>{{ $category->title }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="status">Статус</label>
                <select id="status" name="status">
                    <option value="">Все</option>
                    @foreach (App\Enums\PollStatus::cases() as $status)
                        <option value="{{ $status->value }}" @selected($filters['status'] === $status->value)>{{ $status->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="sort">Сортировка</label>
                <select id="sort" name="sort">
                    <option value="created_desc" @selected($filters['sort'] === 'created_desc')>Сначала новые</option>
                    <option value="created_asc" @selected($filters['sort'] === 'created_asc')>Сначала старые</option>
                    <option value="responses_desc" @selected($filters['sort'] === 'responses_desc')>Больше ответов</option>
                    <option value="responses_asc" @selected($filters['sort'] === 'responses_asc')>Меньше ответов</option>
                </select>
            </div>
            <div style="flex:0;">
                <button type="submit" class="btn">Применить</button>
                <a class="btn btn-secondary" href="{{ route('admin.polls.index') }}">Сбросить</a>
            </div>
        </form>

        @if ($polls->isEmpty())
            <p class="muted">Опросов не найдено.</p>
        @else
            <table>
                <thead>
                <tr>
                    <th>Заголовок</th>
                    <th>Категория</th>
                    <th>Статус</th>
                    <th>Период</th>
                    <th>Вопросов</th>
                    <th>Ответов</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @foreach ($polls as $poll)
                    <tr>
                        <td>{{ $poll->title }}</td>
                        <td>{{ $poll->category->title }}</td>
                        <td><span class="badge badge-{{ $poll->status->value }}">{{ $poll->status->label() }}</span></td>
                        <td class="muted">
                            {{ App\Support\Display::dateTime($poll->starts_at) }} —
                            {{ App\Support\Display::dateTime($poll->ends_at) }}
                        </td>
                        <td>{{ $poll->questions_count }}</td>
                        <td>{{ $poll->responses_count }}</td>
                        <td>
                            <div class="actions">
                                <a class="btn btn-secondary btn-sm" href="{{ route('admin.polls.responses.index', $poll) }}">Ответы</a>
<a class="btn btn-secondary btn-sm" href="{{ route('admin.polls.stats', $poll) }}">Статистика</a>
                                <a class="btn btn-secondary btn-sm" href="{{ route('admin.polls.links.index', $poll) }}">Ссылки</a>
                                @can('update', $poll)
                                    <a class="btn btn-secondary btn-sm" href="{{ route('admin.polls.edit', $poll) }}">Изменить</a>
                                @endcan
                                @can('changeStatus', $poll)
                                    @if ($poll->status->value === 'draft')
                                        <form method="POST" action="{{ route('admin.polls.publish', $poll) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-sm">Опубликовать</button>
                                        </form>
                                    @elseif ($poll->status->value === 'published')
                                        <form method="POST" action="{{ route('admin.polls.close', $poll) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-secondary btn-sm">Закрыть</button>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ route('admin.polls.reopen', $poll) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-sm">Опубликовать снова</button>
                                        </form>
                                    @endif
                                @endcan
                                @can('copy', $poll)
                                    <form method="POST" action="{{ route('admin.polls.copy', $poll) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-secondary btn-sm">Копировать</button>
                                    </form>
                                @endcan
                                @can('delete', $poll)
                                    <form method="POST" action="{{ route('admin.polls.destroy', $poll) }}"
                                          onsubmit="return confirm('Удалить опрос?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-danger btn-sm">Удалить</button>
                                    </form>
                                @endcan
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>

            {{ $polls->links('admin.pagination') }}
        @endif
    </div>
@endsection