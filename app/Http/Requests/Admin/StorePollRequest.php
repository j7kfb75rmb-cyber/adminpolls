<?php

namespace App\Http\Requests\Admin;

use App\Models\Poll;
use Illuminate\Support\Facades\Gate;

class StorePollRequest extends PollRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', Poll::class);
    }
}
