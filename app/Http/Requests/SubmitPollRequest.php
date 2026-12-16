<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Намеренно «мягкие» правила: HTTP-проверки ссылки (404/410/403) должны сработать раньше
 * ошибок формы. Содержательная проверка ответов — AnswerValidator.
 */
class SubmitPollRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'answers' => ['nullable', 'array'],
            '_form_token' => ['nullable', 'string', 'max:100'],
            'link_password' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function answers(): array
    {
        return (array) $this->input('answers', []);
    }
}