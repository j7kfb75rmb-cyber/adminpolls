@php
    $questions = App\Support\PollForm::questions($poll);
    $formJson = App\Support\PollForm::json($mode, $questions, $errors->getBag('default')->getMessages());
    $startsAt = old('starts_at', App\Support\Display::inputValue($poll?->starts_at));
    $endsAt = old('ends_at', App\Support\Display::inputValue($poll?->ends_at));
    $categoryId = (int) old('category_id', $poll?->category_id);
@endphp

@csrf
@isset($method)
    @method($method)
@endisset

@if ($mode === 'locked')
    <div class="notice">Опрос уже опубликован: нельзя добавлять и удалять вопросы и варианты, менять тип, параметры и обязательность.</div>
@elseif ($mode === 'texts')
    <div class="notice">В опросе есть ответы: можно менять только заголовок, описание, период и тексты вопросов и вариантов.</div>
@endif

<label for="title">Заголовок</label>
<input type="text" id="title" name="title" value="{{ old('title', $poll?->title) }}" maxlength="255">
@error('title') <div class="field-error">{{ $message }}</div> @enderror

<label for="description">Описание</label>
<textarea id="description" name="description" maxlength="2000">{{ old('description', $poll?->description) }}</textarea>
@error('description') <div class="field-error">{{ $message }}</div> @enderror

<label for="category_id">Категория</label>
@if ($mode === 'texts')
    <input type="hidden" name="category_id" value="{{ $categoryId }}">
@endif
<select id="category_id" name="category_id" @disabled($mode === 'texts')>
    <option value="">— выберите —</option>
    @foreach ($categories as $category)
        <option value="{{ $category->id }}" @selected($categoryId === $category->id)>{{ $category->title }}</option>
    @endforeach
</select>
@error('category_id') <div class="field-error">{{ $message }}</div> @enderror

<div class="row">
    <div>
        <label for="starts_at">Начало (по Москве)</label>
        <input type="datetime-local" id="starts_at" name="starts_at" value="{{ $startsAt }}">
        @error('starts_at') <div class="field-error">{{ $message }}</div> @enderror
    </div>
    <div>
        <label for="ends_at">Окончание (по Москве)</label>
        <input type="datetime-local" id="ends_at" name="ends_at" value="{{ $endsAt }}">
        @error('ends_at') <div class="field-error">{{ $message }}</div> @enderror
    </div>
</div>

<h2>Вопросы</h2>
@error('questions') <div class="field-error">{{ $message }}</div> @enderror
<div id="questions-root"></div>

@if ($mode === 'full')
    <p><button type="button" class="btn btn-secondary" id="add-question">+ Добавить вопрос</button></p>
@endif

<script type="application/json" id="poll-form-data">{!! $formJson !!}</script>
@push('scripts')
    <script src="{{ asset('js/admin/poll-form.js') }}"></script>
@endpush

<p>
    <button type="submit" class="btn">Сохранить</button>
    <a class="btn btn-secondary" href="{{ route('admin.polls.index') }}">Отмена</a>
</p>