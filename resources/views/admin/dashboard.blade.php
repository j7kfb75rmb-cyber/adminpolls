@extends('admin.layout')

@section('title', 'Главная')

@section('content')
    <div class="card">
        <h1 style="margin-top:0;">Главная</h1>
        <p>Опросов в системе: <strong>{{ $pollsCount }}</strong></p>
        <p>Категорий: <strong>{{ $categoriesCount }}</strong></p>
    </div>
@endsection
