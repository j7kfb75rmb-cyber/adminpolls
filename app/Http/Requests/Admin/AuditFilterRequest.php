<?php

namespace App\Http\Requests\Admin;

use App\Models\AuditLog;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AuditFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('viewAny', AuditLog::class);
    }

    public function rules(): array
    {
        return [
            'user_id' => ['nullable', 'integer', 'min:1'],
            'entity_type' => ['nullable', 'string', 'max:64'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', Rule::when($this->filled('date_from'), ['after_or_equal:date_from'])],
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->url();
    }

    public function filters(): array
    {
        $data = $this->validated();
        $tz = config('polls.display_timezone');

        return [
            'user_id' => isset($data['user_id']) ? (int) $data['user_id'] : null,
            'entity_type' => $data['entity_type'] ?? null,
            'date_from' => $data['date_from'] ?? null,
            'date_to' => $data['date_to'] ?? null,
            'from' => isset($data['date_from']) ? Carbon::createFromFormat('Y-m-d', $data['date_from'], $tz)->startOfDay()->utc() : null,
            'to' => isset($data['date_to']) ? Carbon::createFromFormat('Y-m-d', $data['date_to'], $tz)->endOfDay()->utc() : null,
        ];
    }
}