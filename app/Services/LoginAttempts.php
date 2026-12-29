<?php

namespace App\Services;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The password-guess policy shared by every way of logging in. Each way
 * keeps its own counter, so using up one does not lock out the other.
 *
 * Callers key it per user, never per IP: with TRUSTED_PROXIES set the client
 * IP comes from X-Forwarded-For, which the client may control, and without it
 * everyone behind a reverse proxy shares the address of that proxy.
 */
final class LoginAttempts
{
    // These replace ThrottlesLogins' maxAttempts()/decayMinutes() for the form.
    public const MAX = 5;

    public const DECAY_SECONDS = 60;

    /**
     * Count an attempt and say whether it may go ahead.
     *
     * The attempt is counted before the password is checked, so simultaneous
     * requests cannot all pass the limit while bcrypt runs. The file cache
     * store increments by read-then-write, so the hit is taken under a lock;
     * if the lock cannot be had in time, the attempt is refused. A key
     * already over the limit is refused without taking the lock.
     */
    public static function allow(string $key): bool
    {
        if (RateLimiter::tooManyAttempts($key, self::MAX)) {
            return false;
        }

        try {
            $hits = Cache::lock($key.'|lock', 5)
                ->block(3, fn () => RateLimiter::hit($key, self::DECAY_SECONDS));
        } catch (LockTimeoutException) {
            return false;
        }

        return $hits <= self::MAX;
    }

    public static function clear(string $key): void
    {
        RateLimiter::clear($key);
    }
}
