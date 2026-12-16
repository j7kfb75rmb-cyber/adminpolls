<?php

namespace App\Http\Requests\Admin;

use App\Models\ShortLink;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreShortLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', ShortLink::class);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:64'],
            'max_completions' => ['nullable', 'integer', 'min:1'],
            'expires_at' => ['bail', 'nullable', 'date', function (string $attribute, mixed $value, \Closure $fail) {
                if (Carbon::parse($value, config('polls.display_timezone'))->lte(now())) {
                    $fail('Срок действия должен быть в будущем.');
                }
            }],
            'password' => ['nullable', 'string', 'min:4', 'max:72'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Укажите название ссылки.',
            'name.max' => 'Название не должно быть длиннее :max символов.',
            'max_completions.integer' => 'Лимит должен быть целым числом.',
            'max_completions.min' => 'Лимит не может быть меньше 1.',
            'expires_at.date' => 'Некорректная дата.',
            'password.min' => 'Пароль должен содержать не менее :min символов.',
        ];
    }

    public function payload(): array
    {
        $data = $this->validated();

        return [
            'name' => $data['name'],
            'max_completions' => isset($data['max_completions']) ? (int) $data['max_completions'] : null,
            'expires_at' => isset($data['expires_at'])
                ? Carbon::parse($data['expires_at'], config('polls.display_timezone'))->utc()
                : null,
            'password' => $data['password'] ?? null,
        ];
    }
}