<?php

namespace Tests\Feature\Concerns;

use App\Application;

/**
 * Only classes under App\SupportedApps are used as apps, so a fixture app
 * needs a name there.
 */
trait InstallsAppClasses
{
    /**
     * Make a fixture class known as the class of the app called $name, and
     * return the class string an item of that app holds.
     */
    protected function installAppClass(string $fixture, string $name): string
    {
        $class = Application::classFromName($name);
        if (! class_exists($class, false)) {
            class_alias($fixture, $class);
        }

        return $class;
    }
}
