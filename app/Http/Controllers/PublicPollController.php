<?php

namespace App\Http\Controllers;

use App\Exceptions\PollAccessException;
use App\Http\Requests\SubmitPollRequest;
use App\Services\LinkPasswordGate;
use App\Services\PublicPollService;
use App\Services\ResponseSubmitter;
use App\Support\Display;
use Illuminate\Http\Request;

class PublicPollController extends Controller
{
    public function __construct(
        private readonly PublicPollService $access,
        private readonly ResponseSubmitter $submitter,
        private readonly LinkPasswordGate $passwords,
    ) {
    }

    public function show(Request $request, string $code)
    {
        // Post/Redirect/Get: «спасибо» показывается один раз после успешной отправки
        if ($request->session()->pull('completed_code') === $code) {
            return view('public.message', ['title' => 'Спасибо за прохождение опроса']);
        }

        try {
            $link = $this->access->resolve($code);
        } catch (PollAccessException $e) {
            return $this->deny($e);
        }

        if ($request->cookie("done_{$link->id}")) {
            return view('public.message', ['title' => 'Вы уже прошли этот опрос']);
        }

        $this->access->registerView($request, $link);

        if ($link->password_hash !== null && ! $this->passwords->isUnlocked($request, $link)) {
            return view('public.password', ['link' => $link]);
        }

        $link->poll->load('category', 'questions.options');

        return view('public.poll', [
            'link' => $link,
            'poll' => $link->poll,
            'token' => $this->submitter->issue($link, $request->old('_form_token'))->token,
        ]);
    }

    public function submit(SubmitPollRequest $request, string $code)
    {
        try {
            $link = $this->access->resolve($code);

            if ($request->cookie("done_{$link->id}")) {
                return view('public.message', ['title' => 'Вы уже прошли этот опрос']);
            }

            // без верного пароля форма не принимается: запрос считается попыткой ввода пароля
            if ($link->password_hash !== null && ! $this->passwords->isUnlocked($request, $link)) {
                $this->passwords->attempt($request, $link, (string) $request->input('link_password', ''));

                return redirect()->route('public.poll.show', $code);
            }

            $this->submitter->submit(
                $link->id,
                $request->answers(),
                $request->input('_form_token'),
                (string) $request->ip(),
                $request->userAgent(),
            );
        } catch (PollAccessException $e) {
            return $this->deny($e);
        }

        return redirect()->route('public.poll.show', $code)
            ->with('completed_code', $code)
            ->withCookie(cookie("done_{$link->id}", '1', 60 * 24 * 365));   // зашифрована middleware EncryptCookies
    }

    private function deny(PollAccessException $e)
    {
        if ($e->status === 404) {
            abort(404);   // стандартная страница 404
        }

        return response()->view('public.message', [
            'title' => $e->getMessage(),
            'text' => $e->startsAt ? 'Опрос начнётся '.Display::dateTime($e->startsAt).' (МСК).' : null,
        ], $e->status);
    }
}