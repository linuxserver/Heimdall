<?php

namespace App;

use Illuminate\Http\Request;

/**
 * Builds the breadcrumb trail shown at the top of every page, so visitors can
 * see whether they are on the home dashboard, inside a tag/folder or in one of
 * the admin sections, and can click back up to any earlier step.
 *
 * Each crumb is ['label' => string, 'url' => ?string, 'icon' => ?string]. The
 * last crumb is the current page and carries no url.
 */
class Breadcrumbs
{
    /**
     * @return array<int, array{label: string, url: ?string, icon: ?string}>
     */
    public static function forRequest(Request $request): array
    {
        $route = $request->route();
        $name = $route ? $route->getName() : null;

        $crumbs = [self::crumb(__('app.breadcrumb.home'), route('dash'), 'th')];

        switch ($name) {
            case 'tags.show':
                // A visitor without tiles in the tag is not told its title. The
                // admin role is, as its tag list links here.
                $tag = Item::ofType('tag')->where('url', $route->parameter('slug'))
                    ->when(! adminControlsEnabled($request), fn ($query) => $query->withTilesFor($request))
                    ->first();
                if ($tag) {
                    $crumbs[] = self::crumb($tag->title, $tag->link, 'tag');
                }
                break;

            case 'items.index':
                $crumbs[] = self::crumb(__('app.apps.app_list'), route('items.index'));
                if ($request->boolean('trash')) {
                    $crumbs[] = self::crumb(__('app.breadcrumb.trash'));
                }
                break;
            case 'items.create':
                $crumbs[] = self::crumb(__('app.apps.app_list'), route('items.index'));
                $crumbs[] = self::crumb(__('app.breadcrumb.new'));
                break;
            case 'items.edit':
                $crumbs[] = self::crumb(__('app.apps.app_list'), route('items.index'));
                $crumbs[] = self::crumb(self::title(Item::class, $route->parameter('item'), 'title'));
                break;
            case 'items.import':
                $crumbs[] = self::crumb(__('app.apps.app_list'), route('items.index'));
                $crumbs[] = self::crumb(__('app.import'));
                break;

            case 'tags.index':
                $crumbs[] = self::crumb(__('app.apps.tag_list'), route('tags.index'));
                if ($request->boolean('trash')) {
                    $crumbs[] = self::crumb(__('app.breadcrumb.trash'));
                }
                break;
            case 'tags.create':
                $crumbs[] = self::crumb(__('app.apps.tag_list'), route('tags.index'));
                $crumbs[] = self::crumb(__('app.breadcrumb.new'));
                break;
            case 'tags.edit':
                $crumbs[] = self::crumb(__('app.apps.tag_list'), route('tags.index'));
                $crumbs[] = self::crumb(self::title(Item::class, $route->parameter('tag'), 'title'));
                break;

            case 'users.index':
                $crumbs[] = self::crumb(__('app.user.user_list'), route('users.index'));
                break;
            case 'users.create':
                $crumbs[] = self::crumb(__('app.user.user_list'), route('users.index'));
                $crumbs[] = self::crumb(__('app.breadcrumb.new'));
                break;
            case 'users.edit':
                $crumbs[] = self::crumb(__('app.user.user_list'), route('users.index'));
                $crumbs[] = self::crumb(self::title(User::class, $route->parameter('user'), 'username'));
                break;

            case 'settings.index':
                $crumbs[] = self::crumb(__('app.dashboard.settings'), route('settings.index'));
                break;
            case 'settings.edit':
                $crumbs[] = self::crumb(__('app.dashboard.settings'), route('settings.index'));
                $setting = Setting::find($route->parameter('id'));
                $crumbs[] = self::crumb($setting ? __($setting->label) : __('app.breadcrumb.edit'));
                break;
        }

        // The current page is never a link.
        $last = count($crumbs) - 1;
        $crumbs[$last]['url'] = null;

        return $crumbs;
    }

    private static function crumb(string $label, ?string $url = null, ?string $icon = null): array
    {
        return ['label' => $label, 'url' => $url, 'icon' => $icon];
    }

    /**
     * Resolve the label of the record being edited. The route parameter is
     * either a bound model or a raw id, depending on the controller.
     */
    private static function title(string $model, $value, string $attribute): string
    {
        $record = $value instanceof $model ? $value : $model::find($value);

        return $record && $record->{$attribute} !== null && $record->{$attribute} !== ''
            ? (string) $record->{$attribute}
            : __('app.breadcrumb.edit');
    }
}
