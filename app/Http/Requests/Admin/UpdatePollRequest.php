<?php

namespace App\Http\Requests\Admin;

use Illuminate\Support\Facades\Gate;

class UpdatePollRequest extends PollRequest
{
    public function authorize(): bool
    {
        return Gate::allows('update', $this->route('poll'));
    }
}
