<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\CodeGenerationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreShortLinkRequest;
use App\Models\Poll;
use App\Models\ShortLink;
use App\Services\ShortLinkService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ShortLinkController extends Controller
{
    public function index(Poll $poll): View
    {
        Gate::authorize('viewAny', ShortLink::class);

        return view('admin.links.index', [
            'poll' => $poll,
            'links' => $poll->shortLinks()->orderByDesc('id')->get(),
        ]);
    }

    public function store(StoreShortLinkRequest $request, Poll $poll, ShortLinkService $service): RedirectResponse
    {
        try {
            $link = $service->create(['poll_id' => $poll->id] + $request->payload());
        } catch (CodeGenerationException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.polls.links.index', $poll)
            ->with('success', 'Короткая ссылка создана: '.$link->url());
    }

    public function toggle(ShortLink $link): RedirectResponse
    {
        Gate::authorize('toggle', $link);

        $link->update(['is_active' => ! $link->is_active]);

        return redirect()->route('admin.polls.links.index', $link->poll_id)
            ->with('success', $link->is_active ? 'Ссылка активирована.' : 'Ссылка деактивирована.');
    }

    public function destroy(ShortLink $link): RedirectResponse
    {
        Gate::authorize('delete', $link);

        $link->delete();   // soft delete: код не выдаётся повторно, ответы сохраняются

        return redirect()->route('admin.polls.links.index', $link->poll_id)
            ->with('success', 'Ссылка удалена.');
    }
}