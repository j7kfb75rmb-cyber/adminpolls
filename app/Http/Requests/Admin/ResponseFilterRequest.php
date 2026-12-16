<?php

namespace App\Http\Requests\Admin;

use App\Models\Response;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Фильтры ответов/статистики: ссылка, период «с — по» включительно (границы в поясе варианта). */
class ResponseFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('viewAny', Response::class);
    }

    public function rules(): array
    {
        return [
            'short_link_id' => ['nullable', 'integer', 'min:1'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', Rule::when($this->filled('date_from'), ['after_or_equal:date_from'])],
            'suspicious' => ['nullable', 'boolean'],
        ];
    }

    /** Битый фильтр в адресе открывает ту же страницу без параметров. */
    protected function getRedirectUrl(): string
    {
        return $this->url();
    }

    public function filters(): array
    {
        $data = $this->validated();
        $tz = config('polls.display_timezone');

        return [
            'short_link_id' => isset($data['short_link_id']) ? (int) $data['short_link_id'] : null,
            'date_from' => $data['date_from'] ?? null,
            'date_to' => $data['date_to'] ?? null,
            'suspicious' => (bool) ($data['suspicious'] ?? false),
            'from' => isset($data['date_from'])
                ? Carbon::createFromFormat('Y-m-d', $data['date_from'], $tz)->startOfDay()->utc() : null,
            'to' => isset($data['date_to'])
                ? Carbon::createFromFormat('Y-m-d', $data['date_to'], $tz)->endOfDay()->utc() : null,
        ];
    }
}