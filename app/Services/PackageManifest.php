<?php

namespace App\Services;

use Illuminate\Foundation\PackageManifest as BasePackageManifest;
use Illuminate\Support\Arr;

/**
 * The packages in vendor/ whose service providers and aliases are loaded,
 * without the Ignition debug tool.
 *
 * The releases contain vendor/ as it is committed, and APP_ENV is "local" on
 * nearly every install, so neither require-dev nor the environment keeps its
 * routes out. The framework has its own error page for APP_DEBUG.
 *
 * Left out when the list is read rather than with "dont-discover" in
 * composer.json: that is only looked at when the list is written, and an
 * install that is updated in place keeps the one it has. For the same reason
 * this has to stay when the package is removed from vendor/: such a list still
 * names its service provider, and a missing one stops every request.
 */
class PackageManifest extends BasePackageManifest
{
    protected function getManifest()
    {
        return Arr::except(parent::getManifest(), 'spatie/laravel-ignition');
    }
}
