<?php

namespace Wazza\DomTranslate\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Wazza\DomTranslate\Support\AdminAccess;

/**
 * Guards every route of the translation editor.
 */
class AuthorizeAdmin
{
    public function __construct(private AdminAccess $access)
    {
    }

    /**
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     * @param  string|null  $page  'login' for the login page itself, which only exists in password mode
     */
    public function handle(Request $request, Closure $next, ?string $page = null): Response
    {
        abort_unless($this->access->enabled(), 404);

        $passwordMode = $this->access->mode() === AdminAccess::MODE_PASSWORD;

        if ($page === 'login') {
            abort_unless($passwordMode, 404);
        } elseif (!$this->access->allowed()) {
            return $passwordMode ? redirect()->route('dom-translate.admin.login') : $this->deny($request);
        }

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");

        return $response;
    }

    /**
     * Send guests to the site's own login page (if there is one), and refuse everyone else.
     */
    private function deny(Request $request): never
    {
        if ($this->access->mode() !== null && $this->access->user() === null) {
            $exception = new AuthenticationException('Unauthenticated.', [config('dom_translate.admin.guard') ?: null]);

            try {
                $hasLoginPage = Route::has('login') || $exception->redirectTo($request) !== null;
            } catch (RouteNotFoundException) {
                // Laravel's default redirect expects a `login` route, which not every site has
                $hasLoginPage = false;
            }

            if ($hasLoginPage || $request->expectsJson()) {
                throw $exception;
            }
        }

        abort(403);
    }
}
