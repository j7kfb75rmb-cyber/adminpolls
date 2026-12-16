@extends('admin.layout')

@section('title', 'Категории')

@section('content')
    <div class="page-head">
        <h1>Категории</h1>
        @can('create', App\Models\Category::class)
            <a class="btn" href="{{ route('admin.categories.create') }}">Добавить категорию</a>
        @endcan
    </div>

    <div class="card">
        @if ($categories->isEmpty())
            <p class="muted">Категорий пока нет.</p>
        @else
            <table>
                <thead>
                <tr>
                    <th>Заголовок</th>
                    <th>Опросов</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @foreach ($categories as $category)
                    <tr>
                        <td>{{ $category->title }}</td>
                        <td>{{ $category->polls_count }}</td>
                        <td>
                            <div class="actions">
                                @can('update', $category)
                                    <a class="btn btn-secondary btn-sm" href="{{ route('admin.categories.edit', $category) }}">Изменить</a>
                                @endcan
                                @can('delete', $category)
                                    <form method="POST" action="{{ route('admin.categories.destroy', $category) }}"
                                          onsubmit="return confirm('Удалить категорию?')">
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

            {{ $categories->links('admin.pagination') }}
        @endif
    </div>
@endsection
