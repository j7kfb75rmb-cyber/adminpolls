@extends('admin.layout')

@section('title', 'Новая категория')

@section('content')
    <div class="card" style="max-width:560px;">
        <h1 style="margin-top:0;">Новая категория</h1>
        <form method="POST" action="{{ route('admin.categories.store') }}">
            @include('admin.categories._form')
        </form>
    </div>
@endsection
