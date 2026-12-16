@extends('admin.layout')

@section('title', 'Редактирование категории')

@section('content')
    <div class="card" style="max-width:560px;">
        <h1 style="margin-top:0;">Редактирование категории</h1>
        <form method="POST" action="{{ route('admin.categories.update', $category) }}">
            @method('PUT')
            @include('admin.categories._form')
        </form>
    </div>
@endsection
