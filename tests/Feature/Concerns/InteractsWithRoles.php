<?php

namespace Tests\Feature\Concerns;

use App\Item;
use App\ItemTag;
use App\Setting;

/**
 * Reverse-proxy roles mode (AUTH_ROLES_ENABLE) for feature tests: the proxy
 * forwards the visitor's roles in ROLES_HEADER and "admin" is the admin role.
 */
trait InteractsWithRoles
{
    protected const ROLES_HEADER = 'X-Roles';

    /**
     * Turn on roles mode. Requests then carry the visitor's roles in the
     * ROLES_HEADER header, as the proxy would.
     */
    protected function enableRolesMode(): void
    {
        config([
            'app.auth_roles_enable' => true,
            'app.auth_roles_header' => self::ROLES_HEADER,
            'app.auth_roles_admin' => 'admin',
            'app.auth_roles_delimiter' => ',',
        ]);
    }

    /**
     * The headers of a visitor holding $roles, or of one the proxy sent no
     * roles header for when $roles is null.
     */
    protected function rolesHeaders(?string $roles): array
    {
        return $roles === null ? [] : [self::ROLES_HEADER => $roles];
    }

    /**
     * How the dashboard shows tags: as folders, tags or categories.
     */
    protected function treatTagsAs(string $mode): void
    {
        Setting::where('key', 'treat_tags_as')->update(['value' => $mode]);
    }

    /**
     * A pinned tag. Its url is the lower-cased title.
     */
    protected function addTag(string $title, array $attributes = []): Item
    {
        return Item::factory()->create($attributes + [
            'title' => $title,
            'url' => strtolower($title),
            'type' => 1,
            'pinned' => 1,
        ]);
    }

    /**
     * A pinned item for $role, filed under the tag $tagId (0 is the dash).
     */
    protected function addItemForRole(string $title, ?string $role, int $tagId = 0, array $attributes = []): Item
    {
        $item = Item::factory()->create($attributes + [
            'title' => $title,
            'role' => $role,
            'pinned' => 1,
        ]);

        ItemTag::factory()->create(['item_id' => $item->id, 'tag_id' => $tagId]);

        return $item;
    }
}
