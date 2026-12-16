@extends('public.layout')

@section('title', $title)

@section('content')
    <div class="card">
        <h1 style="margin-top:0;">{{ $title }}</h1>
        @if (! empty($text))
            <p class="muted">{{ $text }}</p>
        @endif
    </div>
@endsection