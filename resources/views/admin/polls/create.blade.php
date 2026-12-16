@extends('admin.layout')

@section('title', 'Новый опрос')

@section('content')
    <div class="card">
        <h1 style="margin-top:0;">Новый опрос</h1>
        <form method="POST" action="{{ route('admin.polls.store') }}">
            @include('admin.polls._form')
        </form>
    </div>
@endsection