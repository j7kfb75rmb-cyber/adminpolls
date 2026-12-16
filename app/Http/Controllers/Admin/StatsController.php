<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ResponseFilterRequest;
use App\Models\Poll;
use App\Models\ShortLink;
use App\Services\StatsService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class StatsController extends Controller
{
    public function show(ResponseFilterRequest $request, Poll $poll, StatsService $stats): View
    {
        Gate::authorize('view', $poll);

        $filters = $request->filters();

        return view('admin.stats.show', [
            'poll' => $poll,
            'filters' => $filters,
            'stats' => $stats->forPoll($poll, Arr::except($filters, 'suspicious')),
            'links' => ShortLink::withTrashed()->where('poll_id', $poll->id)->orderBy('name')->get(),
        ]);
    }
}