<?php

namespace Wazza\DomTranslate\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Wazza\DomTranslate\Controllers\LogController;

/**
 * Decides who may use the translation editor, according to the `dom_translate.admin` config.
 *
 * Exactly one mode is active. Anything that is missing, empty or misspelled denies access.
 */
class AdminAccess
{
    public const MODE_USERS = 'users';
    public const MODE_GATE = 'gate';
    public const MODE_PASSWORD = 'password';

    private const SESSION_KEY = 'dom_translate_admin';

    public function enabled(): bool
    {
        return filter_var($this->config('enabled'), FILTER_VALIDATE_BOOLEAN);
    }

    public function mode(): ?string
    {
        $mode = $this->config('access');

        return in_array($mode, [self::MODE_USERS, self::MODE_GATE, self::MODE_PASSWORD], true) ? $mode : null;
    }

    /**
     * The logged in user of the configured guard (modes `users` and `gate`).
     */
    public function user(): ?Authenticatable
    {
        try {
            return Auth::guard($this->config('guard') ?: null)->user();
        } catch (InvalidArgumentException $e) {
            LogController::log('error', 1, 'Translation editor: ' . $e->getMessage());
            return null;
        }
    }

    public function allowed(): bool
    {
        return match ($this->mode()) {
            self::MODE_USERS => $this->userIsListed($this->user()),
            self::MODE_GATE => $this->userPassesGate($this->user()),
            self::MODE_PASSWORD => $this->hasPasswordSession(),
            default => false,
        };
    }

    /**
     * Description of the current editor, as stored with an edited translation.
     */
    public function editor(): string
    {
        $editor = $this->mode() === self::MODE_PASSWORD
            ? (string) $this->config('username')
            : 'user #' . $this->user()?->getAuthIdentifier();

        return mb_substr($editor, 0, 191);
    }

    /**
     * Try to log in with the configured username and password.
     */
    public function attempt(string $username, string $password): bool
    {
        if (!$this->passwordIsConfigured()) {
            LogController::log('error', 1, 'Translation editor: the username or password hash is missing or invalid.');
            return false;
        }

        // always verify the password, so that the response time does not reveal the username
        $validPassword = password_verify($password, $this->config('password_hash'));
        $validUsername = hash_equals((string) $this->config('username'), $username);

        if (!$validPassword || !$validUsername) {
            return false;
        }

        session()->regenerate();
        session()->put(self::SESSION_KEY, $this->fingerprint());

        return true;
    }

    public function logout(): void
    {
        session()->forget(self::SESSION_KEY);
        session()->regenerate();
        session()->regenerateToken();
    }

    private function userIsListed(?Authenticatable $user): bool
    {
        if ($user === null) {
            return false;
        }

        if (in_array((string) $user->getAuthIdentifier(), $this->list('user_ids'), true)) {
            return true;
        }

        // An unverified address proves nothing: anyone could register with a listed address.
        $email = strtolower(trim((string) ($user->email ?? '')));

        return $email !== ''
            && method_exists($user, 'hasVerifiedEmail')
            && $user->hasVerifiedEmail()
            && in_array($email, array_map('strtolower', $this->list('user_emails')), true);
    }

    private function userPassesGate(?Authenticatable $user): bool
    {
        $gate = $this->config('gate');

        return $user !== null && is_string($gate) && $gate !== '' && Gate::forUser($user)->allows($gate);
    }

    private function hasPasswordSession(): bool
    {
        $fingerprint = session(self::SESSION_KEY);

        return $this->passwordIsConfigured()
            && is_string($fingerprint)
            && hash_equals($this->fingerprint(), $fingerprint);
    }

    private function passwordIsConfigured(): bool
    {
        $hash = $this->config('password_hash');

        // password_get_info() does not recognise a plain text password
        return (string) $this->config('username') !== ''
            && is_string($hash)
            && !empty(password_get_info($hash)['algo']);
    }

    /**
     * Ties a session to the current credentials: changing these logs everyone out.
     */
    private function fingerprint(): string
    {
        return hash_hmac('sha256', $this->config('username') . '|' . $this->config('password_hash'), (string) config('app.key'));
    }

    /**
     * @return array<int, string> values of a config item that is an array or a comma separated string
     */
    private function list(string $key): array
    {
        $values = $this->config($key) ?? [];
        $values = is_array($values) ? $values : explode(',', (string) $values);

        return array_values(array_filter(
            array_map(fn ($value) => trim((string) $value), $values),
            fn (string $value) => $value !== ''
        ));
    }

    private function config(string $key): mixed
    {
        return config('dom_translate.admin.' . $key);
    }
}
