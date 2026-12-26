<?php

namespace Wazza\DomTranslate\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Translations kept in the visitor's session (`dom_translate.use_session`).
 *
 * The entries belong to a version that is shared by all visitors. Correcting a translation starts
 * a new version, after which every session drops its entries and reads the database again.
 */
class SessionCache
{
    private const VERSION_KEY = 'dom_translate_version';
    private const SESSION_KEY = 'dom_translate_cache';

    private ?string $version = null;

    public function get(string $key): ?string
    {
        if (session(self::SESSION_KEY . '.version') !== $this->version()) {
            return null;
        }

        return session(self::SESSION_KEY . '.items.' . $key);
    }

    public function put(string $key, string $value): void
    {
        if (session(self::SESSION_KEY . '.version') !== $this->version()) {
            session()->put(self::SESSION_KEY, ['version' => $this->version(), 'items' => []]);
        }

        session()->put(self::SESSION_KEY . '.items.' . $key, $value);
    }

    /**
     * Invalidate the entries of all visitors.
     */
    public static function invalidate(): void
    {
        Cache::forever(self::VERSION_KEY, Str::random(16));
    }

    private function version(): string
    {
        // Random, so that clearing the application cache can never bring back an old version.
        return $this->version ??= Cache::rememberForever(self::VERSION_KEY, fn () => Str::random(16));
    }
}
