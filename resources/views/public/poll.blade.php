@extends('public.layout')

@section('title', $poll->title)

@section('content')
    <div class="card">
        <h1 style="margin-top:0;">{{ $poll->title }}</h1>
        <p class="muted">Категория: {{ $poll->category->title }}</p>
        <p>{{ $poll->description }}</p>

        <form method="POST" action="{{ route('public.poll.submit', $link->code) }}" id="poll-form" novalidate>
            @csrf
            <input type="hidden" name="_form_token" value="{{ $token }}">
            @error('_form_token') <div class="error">{{ $message }}</div> @enderror
            @error('answers') <div class="error">{{ $message }}</div> @enderror

            @foreach ($poll->questions as $question)
                @php
                    $name = "answers[{$question->id}]";
                    $errorKey = "answers.{$question->id}";
                    $old = old($errorKey);
                @endphp
                <fieldset data-required="{{ $question->is_required ? '1' : '0' }}">
                    <legend>
                        {{ $question->position }}. {{ $question->text }}
                        @if ($question->is_required) <span class="req">*</span> @endif
                    </legend>

                    @if ($question->type->value === 'single')
                        @foreach ($question->options as $option)
                            <label class="opt">
                                <input type="radio" name="{{ $name }}" value="{{ $option->id }}" @checked((string) $old === (string) $option->id)>
                                {{ $option->text }}
                            </label>
                        @endforeach
                    @elseif ($question->type->value === 'multiple')
                        <div class="muted">Выберите от {{ $question->min_choices }} до {{ $question->max_choices }}</div>
                        @foreach ($question->options as $option)
                            <label class="opt">
                                <input type="checkbox" name="{{ $name }}[]" value="{{ $option->id }}"
                                       @checked(in_array((string) $option->id, array_map('strval', (array) $old), true))>
                                {{ $option->text }}
                            </label>
                        @endforeach
                    @elseif ($question->type->value === 'scale')
                        <div class="scale">
                            @for ($i = 1; $i <= $question->scale_max; $i++)
                                <label>
                                    <input type="radio" name="{{ $name }}" value="{{ $i }}" @checked((string) $old === (string) $i)>
                                    {{ $i }}
                                </label>
                            @endfor
                        </div>
                    @else
                        <textarea name="{{ $name }}" rows="3" maxlength="500">{{ is_string($old) ? $old : '' }}</textarea>
                    @endif

                    @error($errorKey) <div class="error">{{ $message }}</div> @enderror
                </fieldset>
            @endforeach

            <button type="submit" id="finish">Завершить опрос</button>
        </form>
    </div>

    <script>
        (function () {
            var form = document.getElementById('poll-form');
            var button = document.getElementById('finish');

            function answered(fieldset) {
                var text = fieldset.querySelector('textarea');
                return text ? text.value.trim() !== '' : fieldset.querySelector('input:checked') !== null;
            }

            function refresh() {
                var ok = true;
                form.querySelectorAll('fieldset[data-required="1"]').forEach(function (fieldset) {
                    if (!answered(fieldset)) { ok = false; }
                });
                button.disabled = !ok;
            }

            form.addEventListener('input', refresh);
            form.addEventListener('change', refresh);
            refresh();
        })();
    </script>
@endsection