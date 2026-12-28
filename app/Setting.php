<?php

namespace App;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Http\Request;
use Illuminate\Session\SessionManager;
use Illuminate\Session\Store;
use enshrined\svgSanitize\Sanitizer;

/**
 * App\Setting
 *
 * @mixin Builder
 * @property int $id
 * @property int $group_id
 * @property string $key
 * @property string $type
 * @property string|null $options
 * @property string $label
 * @property string|null $value
 * @property string $order
 * @property int $system
 * @property-read mixed $edit_value
 * @property-read mixed $list_value
 * @property-read \App\SettingGroup|null $group
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\User[] $users
 * @property-read int|null $users_count
 * @method static Builder|Setting newModelQuery()
 * @method static Builder|Setting newQuery()
 * @method static Builder|Setting query()
 * @method static Builder|Setting whereGroupId($value)
 * @method static Builder|Setting whereId($value)
 * @method static Builder|Setting whereKey($value)
 * @method static Builder|Setting whereLabel($value)
 * @method static Builder|Setting whereOptions($value)
 * @method static Builder|Setting whereOrder($value)
 * @method static Builder|Setting whereSystem($value)
 * @method static Builder|Setting whereType($value)
 * @method static Builder|Setting whereValue($value)
 */
class Setting extends Model
{
    /**
     * The database table used by the model.
     *
     * @var string
     */
    protected $table = 'settings';

    protected $fillable = [
        'id', 'group_id', 'key', 'type', 'options', 'label', 'value', 'order', 'system',
    ];

    /**
     * Tell the Model this Table doesn't support timestamps.
     *
     * @var bool
     */
    public $timestamps = false;

    /**
     * Cache storage for Settings.
     *
     * @var array
     */
    protected static $cache = [];

    public static function getInput(Request $request): object
    {
        $image = $request->file('value');
        if ($image && $image->getClientOriginalExtension() === 'svg') {
            $sanitizer = new Sanitizer();
            $sanitizedSvg = $sanitizer->sanitize(file_get_contents($image->getRealPath()));

            // Verify that the sanitization removed malicious content
            if (strpos($sanitizedSvg, '<script>') !== false) {
                throw new \Exception('SVG contains malicious content and cannot be uploaded.');
            }

            // Save the sanitized SVG back to the file
            file_put_contents($image->getRealPath(), $sanitizedSvg);
        }

        return (object) [
            'value' => $request->input('value'),
            'image' => $image,
        ];
    }

    public function getListValueAttribute()
    {
        if ((bool) $this->system === true) {
            $value = self::_fetch($this->key);
        } else {
            $value = self::fetch($this->key);
        }
        $this->value = $value;
        // HTML, which the settings list outputs as it is
        switch ($this->type) {
            case 'image':
                if (! empty($this->value)) {
                    $value = '<a href="'.e(asset('storage/'.$this->value)).'" title="'.
                        e(__('app.settings.view')).
                        '" target="_blank">'.
                        e(__('app.settings.view')).
                        '</a>';
                } else {
                    $value = e(__('app.options.none'));
                }
                break;
            case 'boolean':
                if ((bool) $this->value === true) {
                    $value = e(__('app.options.yes'));
                } else {
                    $value = e(__('app.options.no'));
                }
                break;
            case 'select':
                // Reading the search providers takes a while: only for a value
                $label = in_array($this->value, [null, '', 'none'], true)
                    ? null
                    : ($this->selectOptions()[(string) $this->value] ?? null);
                $value = e($label ?? __('app.options.none'));
                break;
            default:
                // SettingsSeeder writes these two, and they hold links
                $value = (bool) $this->system === true && in_array($this->key, ['support', 'donate'], true)
                    ? $this->value
                    : e($this->value);
                break;
        }

        return $value;
    }

    /**
     * The form field for the current value, as HTML.
     */
    public function getEditValueAttribute()
    {
        if ((bool) $this->system === true) {
            $value = self::_fetch($this->key);
        } else {
            $value = self::fetch($this->key);
        }
        $this->value = $value;
        switch ($this->type) {
            case 'image':
                $value = '';
                if (isset($this->value) && !empty($this->value)) {
                    $image = e(asset('storage/' . $this->value));
                    $value .= '<a class="setting-view-image" href="' .
                        $image .
                        '" title="' .
                        e(__('app.settings.view')) .
                        '" target="_blank"><img src="' .
                        $image .
                        '" /></a>';
                }
                $value .= '<input type="file" name="value" class="form-control" />';
                if (isset($this->value) && !empty($this->value)) {
                    // Submits the clear form settings/edit.blade.php puts
                    // after the edit form, as forms cannot nest.
                    $value .= '<button type="submit" form="setting-clear" class="link settinglink" title="' .
                        e(__('app.settings.remove')) .
                        '">' .
                        e(__('app.settings.reset')) .
                        '</button>';
                }
    
                break;
            case 'boolean':
                $checked = false;
                if (isset($this->value) && (bool)$this->value === true) {
                    $checked = true;
                }
                $set_checked = ($checked) ? ' checked="checked"' : '';
                $value = '
                <input type="hidden" name="value" value="0" />
                <label class="switch">
                    <input type="checkbox" name="value" value="1"' . $set_checked . ' />
                    <span class="slider round"></span>
                </label>';
    
                break;
            case 'select':
                $value = '<select name="value" class="form-control">';
                foreach ($this->selectOptions() as $key => $opt) {
                    $selected = (string) $this->value === (string) $key ? 'selected' : '';
                    $value .= '<option value="' . e($key) . '" ' . $selected . '>' . e($opt) . '</option>';
                }
                $value .= '</select>';
                break;
            case 'textarea':
                $value = '<textarea name="value" class="form-control" cols="44" rows="15">' . e($this->value) . '</textarea>';
                break;
            default:
                $value = '<input type="text" name="value" class="form-control" value="' . e($this->value) . '" />';
                break;
        }
    
        return $value;
    }
    
    public function group(): BelongsTo
    {
        return $this->belongsTo(\App\SettingGroup::class, 'group_id');
    }

    /**
     *
     * @return mixed
     */
    public static function fetch(string $key)
    {
        $user = self::user();

        return self::_fetch($key, $user);
    }

    // @codingStandardsIgnoreStart
    /**
     *
     * @return mixed
     */
    public static function _fetch(string $key, $user = null)
    {
        // @codingStandardsIgnoreEnd
        //$cachekey = ($user === null) ? $key : $key.'-'.$user->id;
        //if (Setting::cached($cachekey)) {
        //    return Setting::$cache[$cachekey];
        //} else {
        $find = self::where('key', '=', $key)->first();

        if (! is_null($find)) {
            if ((bool) $find->system === true) { // if system variable use global value
                $value = $find->value;
            } else { // not system variable so use user specific value
                // check if user specified value has been set
                //print_r($user);
                $usersetting = $user->settings()->where('id', $find->id)->first();
                //print_r($user->settings);
                //die(var_dump($usersetting));
                //->pivot->value;
                //echo "user: ".$user->id." --- ".$usersettings;
                if (isset($usersetting) && ! empty($usersetting)) {
                    $value = $usersetting->pivot->uservalue;
                } else { // if not get default from base setting
                    //$user->settings()->save($find, ['value' => $find->value]);
                    //$has_setting = $user->settings()->where('id', $find->id)->exists();
                    //if($has_setting) {
                    //    $user->settings()->updateExistingPivot($find->id, ['uservalue' => (string)$find->value]);
                    //} else {
                    //    $user->settings()->save($find, ['uservalue' => (string)$find->value]);
                    //}
                    $value = $find->value;
                }
            }
            //Setting::add($cachekey, $value);

            return $value;
        } else {
            return false;
        }
        //}
    }

    /**
     * @param $value
     */
    public static function add(string $key, $value)
    {
        self::$cache[$key] = $value;
    }

    public static function cached(string $key): bool
    {
        return array_key_exists($key, self::$cache);
    }

    /**
     * The users that belong to the setting.
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(\App\User::class)->using(\App\SettingUser::class)->withPivot('uservalue');
    }

    /**
     * @return \Illuminate\Contracts\Foundation\Application|SessionManager|Store|mixed
     */
    public static function user()
    {
        return User::currentUser();
    }

    /**
     * Tags offered by the default_tag setting, keyed by their taglist slug:
     * the home dashboard first, then the pinned tags by title.
     *
     * @return array<string, string>
     */
    public static function defaultTagOptions(): array
    {
        return Item::taglist()
            ->get()
            ->sortBy(fn (Item $tag) => $tag->id === 0 ? '' : $tag->title)
            ->pluck('title', 'tag_url')
            ->toArray();
    }

    /**
     * What a select setting can be set to: the labels to show, by value.
     *
     * Only the labels of the setting itself are translated. The others are
     * names people chose, which can happen to match a translation key.
     *
     * @return array<string, string>
     */
    public function selectOptions(): array
    {
        return match ($this->key) {
            'search_provider' => Search::providers()->pluck('name', 'id')->toArray(),
            'default_tag' => ['' => __('app.options.none')] + self::defaultTagOptions(),
            default => array_map(fn ($label) => __($label), (array) json_decode((string) $this->options, true)),
        };
    }

    /**
     * Whether $value can be saved: for a select setting, one of its options.
     */
    public function accepts(mixed $value): bool
    {
        if (is_array($value)) {
            return false;
        }

        return $this->type !== 'select' || array_key_exists((string) $value, $this->selectOptions());
    }

    /**
     * Whether the visitor may change this setting. Nobody changes the system
     * ones. custom_js and custom_css are for the admin: the admin role in
     * roles mode, user 1 otherwise. What others saved in them still applies.
     */
    public function isChangeable(): bool
    {
        if ((bool) $this->system === true) {
            return false;
        }

        if (! in_array($this->key, ['custom_js', 'custom_css'], true)) {
            return true;
        }

        return config('app.auth_roles_enable')
            ? adminControlsEnabled()
            : self::user()?->getId() === 1;
    }
}
