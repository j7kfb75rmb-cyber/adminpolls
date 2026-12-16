<?php

namespace App\Http\Requests\Admin;

use Illuminate\Support\Facades\Gate;

class UpdateCategoryRequest extends CategoryRequest
{
    public function authorize(): bool
    {
        return Gate::allows('update', $this->route('category'));
    }

    protected function ignoreId(): ?int
    {
        return $this->route('category')?->id;
    }
}
