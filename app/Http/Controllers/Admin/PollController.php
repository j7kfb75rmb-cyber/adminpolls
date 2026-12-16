<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\PollTransitionException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PollIndexRequest;
use App\Http\Requests\Admin\StorePollRequest;
use App\Http\Requests\Admin\UpdatePollRequest;
use App\Models\Category;
use App\Models\Poll;
use App\Services\PollListService;
use App\Services\PollService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class PollController extends Controller
{
    public function __construct(
        private readonly PollService $polls,
        private readonly PollListService $list,
    ) {
    }

    public function index(PollIndexRequest $request): View
    {
        return view('admin.polls.index', [
            'polls' => $this->list->paginate($request->filters()),
            'filters' => $request->filters(),
            'categories' => Category::orderBy('title')->get(['id', 'title']),
        ]);
    }

    public function trashed(): View
    {
        Gate::authorize('viewAny', Poll::class);

        return view('admin.polls.trashed', ['polls' => $this->list->paginateTrashed()]);
    }

    public function create(): View
    {
        Gate::authorize('create', Poll::class);

        return $this->form(null, PollService::MODE_FULL);
    }

    public function edit(Poll $poll): View
    {
        Gate::authorize('update', $poll);

        $poll->load('questions.options');

        return $this->form($poll, $this->polls->editMode($poll));
    }

    public function store(StorePollRequest $request): RedirectResponse
    {
        $this->polls->create($request->payload());

        return redirect()->route('admin.polls.index')->with('success', 'Опрос успешно создан.');
    }

    public function update(UpdatePollRequest $request, Poll $poll): RedirectResponse
    {
        $this->polls->update($poll, $request->payload());

        return redirect()->route('admin.polls.index')->with('success', 'Опрос успешно обновлён.');
    }

    public function destroy(Poll $poll): RedirectResponse
    {
        Gate::authorize('delete', $poll);

        $this->polls->delete($poll);

        return redirect()->route('admin.polls.index')->with('success', 'Опрос успешно удалён.');
    }

    public function copy(Poll $poll): RedirectResponse
    {
        Gate::authorize('copy', $poll);

        $copy = $this->polls->copy($poll);

        return redirect()->route('admin.polls.index')
            ->with('success', "Опрос успешно скопирован: «{$copy->title}».");
    }

    public function publish(Poll $poll): RedirectResponse
    {
        return $this->changeStatus($poll, fn () => $this->polls->publish($poll), 'Опрос опубликован.');
    }

    public function close(Poll $poll): RedirectResponse
    {
        return $this->changeStatus($poll, fn () => $this->polls->close($poll), 'Опрос закрыт.');
    }

    public function reopen(Poll $poll): RedirectResponse
    {
        return $this->changeStatus($poll, fn () => $this->polls->reopen($poll), 'Опрос снова опубликован.');
    }

    private function form(?Poll $poll, string $mode): View
    {
        return view($poll ? 'admin.polls.edit' : 'admin.polls.create', [
            'poll' => $poll,
            'mode' => $mode,
            'categories' => Category::orderBy('title')->get(['id', 'title']),
        ]);
    }

    private function changeStatus(Poll $poll, callable $action, string $message): RedirectResponse
    {
        Gate::authorize('changeStatus', $poll);

        try {
            $action();
        } catch (PollTransitionException $e) {
            return redirect()->route('admin.polls.index')->with('error', $e->getMessage());
        }

        return redirect()->route('admin.polls.index')->with('success', $message);
    }
}