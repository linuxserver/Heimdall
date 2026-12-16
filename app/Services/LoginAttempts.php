<?php

namespace App\Services;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The password-guess budget shared by every way of logging in.
 *
 * Callers key it per user, never per IP: the default trusted proxies cover
 * the private ranges a Docker port mapping puts every client in, so the
 * client IP comes from X-Forwarded-For, which the client controls.
 */
final class LoginAttempts
{
    public const MAX = 5;

    public const DECAY_SECONDS = 60;

    /**
     * Count an attempt and say whether it may go ahead.
     *
     * The attempt is counted before the password is checked, so simultaneous
     * requests cannot all pass the limit while bcrypt runs. The file cache
     * store increments by read-then-write, so the hit is taken under a lock;
     * if the lock cannot be had in time, the attempt is refused.
     */
    public static function allow(string $key): bool
    {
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
