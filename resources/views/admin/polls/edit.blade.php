@extends('admin.layout')

@section('title', 'Редактирование опроса')

@section('content')
    <div class="card">
        <h1 style="margin-top:0;">Редактирование опроса</h1>
        <form method="POST" action="{{ route('admin.polls.update', $poll) }}">
            @include('admin.polls._form', ['method' => 'PUT'])
        </form>
    </div>
@endsection