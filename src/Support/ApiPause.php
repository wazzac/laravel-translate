<?php

namespace Wazza\DomTranslate\Support;

use Exception;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Support\Facades\Cache;
use Throwable;
use Wazza\DomTranslate\Controllers\LogController;
use Wazza\DomTranslate\Exceptions\CloudTranslateException;

/**
 * Leaves the API alone for a while after an error that every other phrase would run into as well.
 * Without this, each new phrase on a page would make its own failing call.
 */
class ApiPause
{
    /** Seconds to pause after a timeout, rate limit or server error. Applies to the current request only. */
    private const SECONDS = 30;

    /** Seconds to pause after the API refused the key. Kept in the cache, so it applies to all requests. */
    private const SECONDS_REFUSED = 300;

    private const CACHE_KEY = 'dom_translate_api_pause_';

    /** Timestamp at which the pause ends (null = the cache was not checked yet) */
    private ?int $until = null;

    /**
     * Whether an error would also occur for other phrases.
     */
    public static function isNeededFor(Exception $e): bool
    {
        return $e instanceof TransferException
            || ($e instanceof CloudTranslateException && $e->affectsAllPhrases());
    }

    public function isActive(): bool
    {
        $this->until ??= (int) $this->cache(fn () => Cache::get($this->cacheKey()));

        return now()->getTimestamp() < $this->until;
    }

    public function start(Exception $e): void
    {
        $refused = $e instanceof CloudTranslateException && $e->isRefused();
        $seconds = $refused ? self::SECONDS_REFUSED : self::SECONDS;
        $this->until = now()->getTimestamp() + $seconds;

        if ($refused) {
            $this->cache(fn () => Cache::put($this->cacheKey(), $this->until, $seconds));
        }

        LogController::log('warning', 1, "No API calls for {$seconds} seconds"
            . ($refused ? '.' : ' (current request only).') . ' New phrases are shown in the source language.');
    }

    /**
     * End the pause for all requests, once the API is known to work again.
     */
    public function clear(): void
    {
        $this->until = 0;
        $this->cache(fn () => Cache::forget($this->cacheKey()));
    }

    /**
     * Depends on the provider and its settings, so that a new API key is used immediately.
     */
    private function cacheKey(): string
    {
        $provider = config('dom_translate.api.provider');

        return self::CACHE_KEY . hash('sha256', serialize([$provider, config('dom_translate.api.' . $provider)]));
    }

    /**
     * Translations must keep working if the site has no working cache, i.e. if its table does not exist.
     */
    private function cache(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (Throwable $e) {
            LogController::log('warning', 2, 'The API pause could not be read from or saved in the cache: ' . $e->getMessage());
            return null;
        }
    }
}
