@extends('admin.layout')

@section('title', 'API-токены')

@section('content')
    <div class="page-head"><h1>API-токены</h1></div>

    @if (session('new_token'))
        <div class="notice">Новый токен (показывается один раз): <code>{{ session('new_token') }}</code></div>
    @endif

    <div class="card" style="margin-bottom:16px;">
        <form method="POST" action="{{ route('admin.api-tokens.store') }}">
            @csrf
            <label for="name">Название токена</label>
            <input type="text" id="name" name="name" value="{{ old('name') }}" maxlength="64">
            @error('name') <div class="field-error">{{ $message }}</div> @enderror
            <p><button type="submit" class="btn">Создать токен</button></p>
        </form>
    </div>

    <div class="card">
        @if ($tokens->isEmpty())
            <p class="muted">Токенов пока нет.</p>
        @else
            <table>
                <thead><tr><th>Название</th><th>Создан</th><th>Последнее использование</th><th>Статус</th><th></th></tr></thead>
                <tbody>
                @foreach ($tokens as $token)
                    <tr>
                        <td>{{ $token->name }}</td>
                        <td>{{ App\Support\Display::dateTime($token->created_at) }}</td>
                        <td>{{ App\Support\Display::dateTime($token->last_used_at) }}</td>
                        <td>{{ $token->revoked_at ? 'отозван' : 'активен' }}</td>
                        <td>
                            @unless ($token->revoked_at)
                                <form method="POST" action="{{ route('admin.api-tokens.revoke', $token) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-danger btn-sm">Отозвать</button>
                                </form>
                            @endunless
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection