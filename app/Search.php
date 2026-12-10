<?php

namespace App;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Request as Input;
use Yaml;

abstract class Search
{
    /**
     * List of all search providers
     *
     * @return Collection
     */
    public static function providers(): Collection
    {
        $providers = self::standardProviders();
        $providers = $providers + self::appProviders();

        return collect($providers);
    }

    /**
     * Gets details for a single provider
     *
     * @return false|object
     */
    public static function providerDetails($provider)
    {
        $providers = self::providers();
        if (! isset($providers[$provider])) {
            return false;
        }

        return (object) $providers[$provider] ?? false;
    }

    /**
     * Array of the standard providers
     *
     * @return array
     */
    public static function standardProviders(): array
    {
        // $providers = json_decode(file_get_contents(storage_path('app/searchproviders.json')));
        // print_r($providers);
        $providers = Yaml::parseFile(storage_path('app/searchproviders.yaml'));
        $all = [];
        foreach ($providers as $key => $provider) {
            $all[$key] = $provider;
            $all[$key]['type'] = 'standard';
        }

        return $all;
    }

    /**
     * Loops through users apps to see if app is a search provider, might be worth
     * looking into caching this at some point
     *
     * @return array
     */
    public static function appProviders(): array
    {
        $providers = [];
        $userapps = Item::all();
        foreach ($userapps as $app) {
            if (empty($app->class)) {
                continue;
            }
            if (($provider = Item::isSearchProvider($app->class)) !== false) {
                $name = Item::nameFromClass($app->class);
                $providers[$app->id] = [
                    'id' => $app->id,
                    'type' => $provider->type,
                    'class' => $app->class,
                    'url' => $app->url,
                    'name' => $app->title,
                    'colour' => $app->colour,
                    'icon' => $app->icon,
                    'description' => $app->description,
                ];
            }
        }

        return $providers;
    }

    /**
     * Whether a pinned provider applies to every folder ('global') or each
     * folder keeps its own ('folder').
     */
    public static function pinScope(): string
    {
        return Setting::fetch('search_pin_scope') === 'folder' ? 'folder' : 'global';
    }

    /**
     * The favourite provider for a folder: its own pin when pins are kept per
     * folder, otherwise the default search provider.
     */
    public static function pinnedProvider(int $tag = 0): ?string
    {
        if (self::pinScope() === 'folder') {
            $pins = self::folderPins();
            if (isset($pins[$tag]) && self::providerDetails($pins[$tag]) !== false) {
                return (string) $pins[$tag];
            }
        }

        $default = Setting::fetch('search_provider');

        return $default ? (string) $default : null;
    }

    /**
     * Pin a provider as the favourite, for every folder or for one folder
     * depending on the scope. Pinning the provider a folder already has
     * pinned removes that folder's pin, so it falls back to the default.
     *
     * @return string|null the favourite now in effect for the folder
     */
    public static function pin(string $provider, int $tag = 0): ?string
    {
        if (self::pinScope() === 'folder') {
            $pins = self::folderPins();
            if (isset($pins[$tag]) && (string) $pins[$tag] === $provider) {
                unset($pins[$tag]);
            } else {
                $pins[$tag] = $provider;
            }
            self::saveUserSetting('search_provider_pins', json_encode((object) $pins));
        } else {
            self::saveUserSetting('search_provider', $provider);
        }

        return self::pinnedProvider($tag);
    }

    /**
     * @return array<int|string, string>
     */
    private static function folderPins(): array
    {
        $pins = json_decode((string) Setting::fetch('search_provider_pins'), true);

        return is_array($pins) ? $pins : [];
    }

    private static function saveUserSetting(string $key, string $value): void
    {
        $setting = Setting::where('key', $key)->first();
        $user = User::currentUser();
        if (! $setting || ! $user) {
            return;
        }

        $user->settings()->detach($setting->id);
        $user->settings()->save($setting, ['uservalue' => $value]);
    }

    /**
     * Outputs the search form
     *
     * @param  int  $tag  the folder being viewed, 0 for the home dashboard
     * @param  bool  $canPin  whether to offer the pin buttons
     */
    public static function form(int $tag = 0, bool $canPin = false): string
    {
        $output = '';
        $homepage_search = Setting::fetch('homepage_search');
        $search_provider = Setting::where('key', '=', 'search_provider')->first();

        // return early if search isn't applicable
        if ((bool) $homepage_search !== true) {
            return $output;
        }
        $pinned = self::pinnedProvider($tag);
        $user_search_provider = Input::get('p') ?? $pinned ?? 'none';

        if ((bool) $search_provider) {
            if ((bool) $user_search_provider) {
                $providers = self::providers();
                $providerCount = count($providers);

                // If there's only one provider, use its key instead of the user's setting
                if ($providerCount === 1) {
                    $user_search_provider = $providers->keys()->first();
                }

                $output .= '<div class="searchform">';
                $output .= '<form action="'.url('search').'"'.getLinkTargetAttribute().' method="get">';
                $output .= '<div id="search-container" class="input-container">';

                // Only show dropdown if there's more than one provider
                if ($providerCount > 1) {
                    $output .= self::providerPicker(
                        $providers,
                        (string) $user_search_provider,
                        $pinned,
                        $tag,
                        $canPin
                    );
                } else {
                    // Hidden input for single provider
                    $output .= '<input type="hidden" name="provider" value="'.e($user_search_provider).'" />';
                }

                $output .= '<input type="text" name="q" value="'.e(Input::get('q') ?? '').'" class="homesearch" autofocus placeholder="'.__('app.settings.search').'..." />';
                $output .= '<button type="submit">'.ucwords(__('app.settings.search')).'</button>';
                $output .= '</div>';
                $output .= '</form>';
                $output .= '</div>';
            }
        }

        return $output;
    }

    /**
     * The provider dropdown: a styled menu with a pin on each provider, backed
     * by the plain select the form submits (and the tile filter reads).
     */
    private static function providerPicker(
        Collection $providers,
        string $selected,
        ?string $pinned,
        int $tag,
        bool $canPin
    ): string {
        return view('partials.search-provider-picker', [
            'providers' => $providers,
            'selected' => $selected,
            'pinned' => $pinned,
            'tag' => $tag,
            'canPin' => $canPin,
            'scope' => self::pinScope(),
            'current' => $providers->has($selected) ? $providers[$selected]['name'] : $providers->first()['name'],
        ])->render();
    }
}
