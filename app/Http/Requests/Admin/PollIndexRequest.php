<?php

namespace App\Http\Requests\Admin;

use App\Enums\PollStatus;
use App\Models\Poll;
use App\Services\PollListService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Фильтры списка опросов (параметры в адресной строке). */
class PollIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('viewAny', Poll::class);
    }

    public function rules(): array
    {
        return [
            'category_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::enum(PollStatus::class)],
            'search' => ['nullable', 'string', 'max:255'],
            'sort' => ['nullable', Rule::in(PollListService::SORTS)],
        ];
    }

    /** Битый адрес вроде ?status=xyz открывает чистый список, а не страницу с ошибкой. */
    protected function getRedirectUrl(): string
    {
        return route('admin.polls.index');
    }

    public function filters(): array
    {
        $data = $this->validated();
        $search = isset($data['search']) ? trim($data['search']) : null;

        return [
            'category_id' => isset($data['category_id']) ? (int) $data['category_id'] : null,
            'status' => $data['status'] ?? null,
            'search' => $search === '' ? null : $search,
            'sort' => $data['sort'] ?? 'created_desc',
        ];
    }
}