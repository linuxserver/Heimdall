<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;

/**
 * heimdall-gusgato: same rule as the admin controls in the views. Anyone who
 * got past the "allowed" middleware may change their own dashboard, except in
 * roles mode, where only the admin role may.
 */
trait ChecksRolesAdmin
{
    protected function mayEdit(Request $request): bool
    {
        if (! config('app.auth_roles_enable')) {
            return true;
        }

        $roles = $request->server(config('app.auth_roles_http_header')) ?? '';

        return in_array(
            config('app.auth_roles_admin'),
            explode(config('app.auth_roles_delimiter'), (string) $roles)
        );
    }
}
