<?php

namespace Wazza\DomTranslate\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Wazza\DomTranslate\Controllers\LogController;
use Wazza\DomTranslate\Support\AdminAccess;

/**
 * Login of the translation editor in `password` mode.
 */
class AdminLoginController extends Controller
{
    /** Failed attempts allowed per minute: per IP address, and in total (against distributed guessing). */
    private const MAX_ATTEMPTS_PER_IP = 5;
    private const MAX_ATTEMPTS_TOTAL = 30;

    public function show(AdminAccess $access): View|RedirectResponse
    {
        return $access->allowed()
            ? redirect()->route('dom-translate.admin.index')
            : view('dom-translate::admin.login');
    }

    public function login(Request $request, AdminAccess $access): RedirectResponse
    {
        $request->validate([
            'username' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $limits = [
            'dom-translate-admin:' . $request->ip() => self::MAX_ATTEMPTS_PER_IP,
            'dom-translate-admin' => self::MAX_ATTEMPTS_TOTAL,
        ];

        foreach ($limits as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw ValidationException::withMessages([
                    'username' => 'Too many attempts. Try again in ' . RateLimiter::availableIn($key) . ' seconds.',
                ]);
            }
        }

        if (!$access->attempt($request->input('username'), $request->input('password'))) {
            foreach (array_keys($limits) as $key) {
                RateLimiter::hit($key);
            }
            LogController::log('warning', 1, 'Translation editor: failed login from ' . $request->ip());

            throw ValidationException::withMessages(['username' => 'The username or password is incorrect.']);
        }

        RateLimiter::clear('dom-translate-admin:' . $request->ip());

        return redirect()->route('dom-translate.admin.index');
    }

    public function logout(AdminAccess $access): RedirectResponse
    {
        $access->logout();

        return redirect()->route('dom-translate.admin.login');
    }
}
