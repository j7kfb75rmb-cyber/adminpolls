@extends('admin.layout')

@section('title', 'Короткие ссылки')

@section('content')
    <div class="page-head">
        <h1>Ссылки опроса «{{ $poll->title }}»</h1>
        <a class="btn btn-secondary" href="{{ route('admin.polls.index') }}">К опросам</a>
    </div>

    @can('create', App\Models\ShortLink::class)
        <div class="card" style="margin-bottom:16px;">
            <h2 style="margin-top:0;">Новая ссылка</h2>
            <form method="POST" action="{{ route('admin.polls.links.store', $poll) }}">
                @csrf
                <div class="row">
                    <div>
                        <label for="name">Название</label>
                        <input type="text" id="name" name="name" value="{{ old('name') }}" maxlength="64" placeholder="Рассылка в Telegram">
                        @error('name') <div class="field-error">{{ $message }}</div> @enderror
                    </div>
                    <div>
                        <label for="max_completions">Лимит прохождений</label>
                        <input type="number" id="max_completions" name="max_completions" value="{{ old('max_completions') }}" min="1">
                        @error('max_completions') <div class="field-error">{{ $message }}</div> @enderror
                    </div>
                    <div>
                        <label for="expires_at">Действует до (по Москве)</label>
                        <input type="datetime-local" id="expires_at" name="expires_at" value="{{ old('expires_at') }}">
                        @error('expires_at') <div class="field-error">{{ $message }}</div> @enderror
                    </div>
                    <div>
                        <label for="password">Пароль (необязательно)</label>
                        <input type="password" id="password" name="password" autocomplete="new-password">
                        @error('password') <div class="field-error">{{ $message }}</div> @enderror
                    </div>
                </div>
                <p><button type="submit" class="btn">Создать ссылку</button></p>
            </form>
        </div>
    @endcan

    <div class="card">
        @if ($links->isEmpty())
            <p class="muted">Ссылок пока нет.</p>
        @else
            <table>
                <thead>
                <tr>
                    <th>Название</th><th>Ссылка</th><th>Переходы</th><th>Прохождения</th>
                    <th>Конверсия</th><th>Остаток лимита</th><th>Срок</th><th>Статус</th><th></th>
                </tr>
                </thead>
                <tbody>
                @foreach ($links as $link)
                    <tr>
                        <td>{{ $link->name }} @if ($link->password_hash) <span class="muted" title="Защищена паролем">🔒</span> @endif</td>
                        <td><code>{{ $link->url() }}</code></td>
                        <td>{{ $link->views_count }}</td>
                        <td>{{ $link->completions_count }}</td>
                        <td>{{ $link->conversion() === null ? '—' : number_format($link->conversion(), 1, '.', '').'%' }}</td>
                        <td>{{ $link->remaining() ?? '—' }}</td>
                        <td class="muted">{{ App\Support\Display::dateTime($link->expires_at) }}</td>
                        <td>{{ $link->statusLabel() }}</td>
                        <td>
                            <div class="actions">
                                @can('toggle', $link)
                                    <form method="POST" action="{{ route('admin.links.toggle', $link) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-secondary btn-sm">{{ $link->is_active ? 'Деактивировать' : 'Активировать' }}</button>
                                    </form>
                                @endcan
                                @can('delete', $link)
                                    <form method="POST" action="{{ route('admin.links.destroy', $link) }}" onsubmit="return confirm('Удалить ссылку без возможности восстановления?')">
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
        @endif
    </div>
@endsection