<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ApiTokenController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', ApiToken::class);

        return view('admin.api-tokens.index', ['tokens' => ApiToken::orderByDesc('id')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', ApiToken::class);

        $data = $request->validate(
            ['name' => ['required', 'string', 'max:64']],
            ['name.required' => 'Укажите название токена.', 'name.max' => 'Название не должно быть длиннее :max символов.']
        );

        $plain = Str::random(40);

        ApiToken::create([
            'name' => $data['name'],
            'token_hash' => hash('sha256', $plain),   // в БД только хеш
            'created_by' => $request->user()->id,
        ]);

        // токен виден один раз: хранится только во flash-сессии
        return redirect()->route('admin.api-tokens.index')
            ->with('new_token', $plain)
            ->with('success', 'Токен создан. Скопируйте его сейчас: больше он показан не будет.');
    }

    public function revoke(ApiToken $apiToken): RedirectResponse
    {
        Gate::authorize('update', $apiToken);

        if ($apiToken->revoked_at === null) {
            $apiToken->revoked_at = now();
            $apiToken->save();
        }

        return redirect()->route('admin.api-tokens.index')->with('success', 'Токен отозван.');
    }
}