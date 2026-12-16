<?php

namespace App\Http\Requests\Admin;

use App\Models\Category;
use Illuminate\Support\Facades\Gate;

class StoreCategoryRequest extends CategoryRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', Category::class);
    }
}
