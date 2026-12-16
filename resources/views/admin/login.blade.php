@extends('admin.layout')

@section('title', 'Вход')

@section('content')
    <div class="card" style="max-width:420px; margin:48px auto;">
        <h1 style="margin-top:0;">Вход в админ-панель</h1>

        @if ($errors->any() && ! $errors->has('login') && ! $errors->has('password'))
            <div class="alert alert-error">Проверьте введённые данные.</div>
        @endif

        <form method="POST" action="{{ route('admin.login.store') }}">
            @csrf

            <label for="login">Логин</label>
            <input type="text" id="login" name="login" value="{{ old('login') }}" maxlength="64" autofocus required>
            @error('login')
                <div class="field-error">{{ $message }}</div>
            @enderror

            <label for="password">Пароль</label>
            <input type="password" id="password" name="password" required>
            @error('password')
                <div class="field-error">{{ $message }}</div>
            @enderror

            <p><button type="submit" class="btn">Войти</button></p>
        </form>
    </div>
@endsection
