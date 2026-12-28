<?php

namespace Tests\Feature\Concerns;

use App\Setting;
use App\User;

/**
 * The seeded settings, and the values users have of their own. That is user 1
 * unless another user is given.
 */
trait InteractsWithSettings
{
    protected function setting(string $key): Setting
    {
        return Setting::where('key', $key)->firstOrFail();
    }

    protected function savedValue(string $key, ?User $user = null): ?string
    {
        return ($user ?? User::find(1))->settings()->where('key', $key)->first()?->pivot->uservalue;
    }

    /**
     * Store a value whether or not it is one that could be saved now.
     */
    protected function store(string $key, ?string $value, ?User $user = null): Setting
    {
        $setting = $this->setting($key);
        ($user ?? User::find(1))->settings()->syncWithoutDetaching([$setting->id => ['uservalue' => $value]]);

        return $setting;
    }
}
