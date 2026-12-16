@extends('public.layout')

@section('title', 'Доступ по паролю')

@section('content')
    <div class="card">
        <h1 style="margin-top:0;">Опрос защищён паролем</h1>
        <form method="POST" action="{{ route('public.poll.submit', $link->code) }}">
            @csrf
            <label for="link_password">Пароль</label>
            <input type="password" id="link_password" name="link_password" autofocus>
            @error('link_password') <div class="error">{{ $message }}</div> @enderror
            <p><button type="submit">Продолжить</button></p>
        </form>
    </div>
@endsection