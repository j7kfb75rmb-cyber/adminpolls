<?php

namespace App\Http\Requests\Admin;

use App\Models\Category;
use Illuminate\Foundation\Http\FormRequest;

abstract class CategoryRequest extends FormRequest
{
    /** id редактируемой категории (чтобы она не конфликтовала сама с собой) */
    protected function ignoreId(): ?int
    {
        return null;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('title'))) {
            $this->merge(['title' => trim($this->input('title'))]);
        }
    }

    public function rules(): array
    {
        return [
            'title' => [
                'bail', 'required', 'string', 'min:3', 'max:255',
                function (string $attribute, mixed $value, \Closure $fail) {
                    // «Спорт» и « спорт » — дубликаты
                    $exists = Category::where('title_normalized', mb_strtolower(trim($value)))
                        ->when($this->ignoreId(), fn ($q, $id) => $q->whereKeyNot($id))
                        ->exists();

                    if ($exists) {
                        $fail('Категория с таким названием уже существует.');
                    }
                },
            ],
        ];
    }

    public function attributes(): array
    {
        return ['title' => 'заголовок'];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Укажите заголовок категории.',
            'title.min' => 'Заголовок должен содержать не менее :min символов.',
            'title.max' => 'Заголовок не должен быть длиннее :max символов.',
        ];
    }
}
