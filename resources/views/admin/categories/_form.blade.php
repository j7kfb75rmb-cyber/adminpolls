@csrf

<label for="title">Заголовок</label>
<input type="text" id="title" name="title" value="{{ old('title', $category->title ?? '') }}" maxlength="255" required autofocus>
@error('title')
    <div class="field-error">{{ $message }}</div>
@enderror

<p>
    <button type="submit" class="btn">Сохранить</button>
    <a class="btn btn-secondary" href="{{ route('admin.categories.index') }}">Отмена</a>
</p>
