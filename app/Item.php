<?php

namespace App;

use GuzzleHttp\Psr7\Exception\MalformedUriException;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriComparator;
use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Http\Request;
use stdClass;
use Symfony\Component\ClassLoader\ClassMapGenerator;
use Symfony\Component\HttpFoundation\Response;

// @codingStandardsIgnoreStart
/**
 * App\Item
 *
 * @property int $id
 * @property string $title
 * @property string|null $colour
 * @property string|null $icon
 * @property string $url
 * @property string|null $description
 * @property int $pinned
 * @property int $order
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property int $type
 * @property int $user_id
 * @property string|null $class
 * @property string|null $appid
 * @property string|null $appdescription
 * @property string|null $role
 * @property-read \Illuminate\Database\Eloquent\Collection|Item[] $children
 * @property-read int|null $children_count
 * @property-read string $droppable
 * @property-read string $icon_url
 * @property-read \Illuminate\Contracts\Foundation\Application|\Illuminate\Contracts\Routing\UrlGenerator|mixed|string $link
 * @property-read string $link_icon
 * @property-read string $link_target
 * @property-read string $link_type
 * @property-read \Illuminate\Database\Eloquent\Collection|Item[] $parents
 * @property-read int|null $parents_count
 * @property-read \App\User|null $user
 * @method static \Database\Factories\ItemFactory factory(...$parameters)
 * @method static Builder|Item newModelQuery()
 * @method static Builder|Item newQuery()
 * @method static Builder|Item forRoles(\Illuminate\Http\Request $request)
 * @method static Builder|Item ofType($type)
 * @method static \Illuminate\Database\Query\Builder|Item onlyTrashed()
 * @method static Builder|Item pinned()
 * @method static Builder|Item openTo(\Illuminate\Http\Request $request)
 * @method static Builder|Item tagPage(string $slug, \Illuminate\Http\Request $request)
 * @method static Builder|Item withTilesFor(\Illuminate\Http\Request $request)
 * @method static Builder|Item shownToVisitor()
 * @method static Builder|Item query()
 * @method static Builder|Item whereAppdescription($value)
 * @method static Builder|Item whereRole($value)
 * @method static Builder|Item whereAppid($value)
 * @method static Builder|Item whereClass($value)
 * @method static Builder|Item whereColour($value)
 * @method static Builder|Item whereCreatedAt($value)
 * @method static Builder|Item whereDeletedAt($value)
 * @method static Builder|Item whereDescription($value)
 * @method static Builder|Item whereIcon($value)
 * @method static Builder|Item whereId($value)
 * @method static Builder|Item whereOrder($value)
 * @method static Builder|Item wherePinned($value)
 * @method static Builder|Item whereTitle($value)
 * @method static Builder|Item whereType($value)
 * @method static Builder|Item whereUpdatedAt($value)
 * @method static Builder|Item whereUrl($value)
 * @method static Builder|Item whereUserId($value)
 * @method static \Illuminate\Database\Query\Builder|Item withTrashed()
 * @method static \Illuminate\Database\Query\Builder|Item withoutTrashed()
 * @mixin \Eloquent
 */
// @codingStandardsIgnoreEnd
class Item extends Model
{
    use SoftDeletes;

    use HasFactory;

    /** The colour of a tile that has none of its own */
    public const DEFAULT_COLOUR = '#161b1f';

    protected static function boot(): void
    {
        parent::boot();

        static::addGlobalScope('user_id', function (Builder $builder) {
            $current_user = User::currentUser();
            if ($current_user) {
                $builder->where(function ($query) use ($current_user) {
                    $query->where('user_id', $current_user->getId())->orWhere('user_id', 0);
                });
            } else {
                $builder->where('user_id', 0);
            }
        });
    }

    protected $fillable = [
        'title',
        'url',
        'colour',
        'icon',
        'appdescription',
        'description',
        'pinned',
        'order',
        'type',
        'class',
        'user_id',
        'tag_id',
        'appid',
        'role',
    ];



    /**
     * Scope a query to only include pinned items.
     */
    public function scopePinned(Builder $query): Builder
    {
        return $query->where('pinned', 1);
    }

    /**
     * Scope a query to the items the visitor may know of. That is every item,
     * unless the user has a password and the visitor has not logged in: then
     * it is the pinned ones of a public dashboard (public_front), and none of
     * a private one.
     */
    public function scopeShownToVisitor(Builder $query): Builder
    {
        $user = User::currentUser();
        if ($user?->isOpenToVisitor()) {
            return $query;
        }

        return $user?->public_front ? $query->pinned() : $query->whereIn('id', []);
    }

    /**
     * Whether the visitor may know of this item or tag, as in
     * scopeShownToVisitor(), for the pages a visitor can open. The home tag is
     * the dashboard itself.
     */
    public function isShownToVisitor(): bool
    {
        return $this->id === 0 || $this->pinned || User::currentUser()?->isOpenToVisitor();
    }

    /**
     * Scope a query to the tags shown in the dashboard taglist: the home
     * dashboard (root tag, id 0) plus every pinned tag.
     */
    public function scopeTaglist(Builder $query): Builder
    {
        return $query->where('id', 0)->orWhere(function (Builder $query) {
            $query->where('type', 1)->pinned();
        });
    }

    /**
     * Scope a query to the items the roles forwarded with the request
     * (requestRoles()) give access to. Does nothing unless roles mode
     * (AUTH_ROLES_ENABLE) is on.
     */
    public function scopeForRoles(Builder $query, Request $request): Builder
    {
        if (! config('app.auth_roles_enable')) {
            return $query;
        }

        return $query->whereIn('role', requestRoles($request));
    }

    /**
     * Scope a query of tags to those holding a pinned item the roles
     * forwarded with the request give access to, so a visitor is not shown
     * tags that would be empty for them. Does nothing unless roles mode is on.
     */
    public function scopeWithTilesFor(Builder $query, Request $request): Builder
    {
        if (! config('app.auth_roles_enable')) {
            return $query;
        }

        return $query->whereHas('children', fn (Builder $query) => $query->forRoles($request)->pinned());
    }

    /**
     * Scope a query of items and tags to those that open for the visitor. In
     * roles mode a visitor without the admin role only gets the tags that hold
     * tiles for them. The admin role gets the empty ones too, as its tag list
     * links there.
     */
    public function scopeOpenTo(Builder $query, Request $request): Builder
    {
        if (adminControlsEnabled($request)) {
            return $query;
        }

        return $query->where(fn (Builder $query) => $query->where('type', 0)
            ->orWhere(fn (Builder $query) => $query->withTilesFor($request)));
    }

    /**
     * Scope a query to the tag whose page has the address $slug, when it opens
     * for the visitor. Addresses are made from titles, so the home tag can get
     * that of another tag. It comes last then, as it has the dashboard.
     */
    public function scopeTagPage(Builder $query, string $slug, Request $request): Builder
    {
        return $query->ofType('tag')->where('url', $slug)->openTo($request)
            ->orderByRaw('id = 0');
    }

    /**
     * Whether the visitor looks after the rows that are everyone's: the admin
     * role in roles mode, user 1 otherwise. That includes a guest who sees the
     * public dashboard of user 1, so a page open to guests has to ask
     * User::isOpenToVisitor() as well.
     */
    public static function visitorIsAdmin(): bool
    {
        return config('app.auth_roles_enable')
            ? adminControlsEnabled()
            : User::currentUser()?->getId() === 1;
    }

    /**
     * Whether the visitor may change this item or tag, and read its stored
     * config. Every route that does either asks this, or isDeletable():
     *
     * - the admin (visitorIsAdmin()) changes every row they can see, the
     *   shared ones (user_id 0) and the home tag (id 0) included;
     * - with roles mode off, users also change their own rows. The home tag is
     *   everyone's, whichever user it was once saved for.
     *
     * Filing an item under a tag changes the item, not the tag.
     */
    public function isChangeable(): bool
    {
        return self::visitorIsAdmin() || (
            ! config('app.auth_roles_enable') &&
            $this->id !== 0 &&
            (int) $this->user_id === User::currentUser()?->getId()
        );
    }

    /**
     * Whether the visitor may delete this item or tag: any that they may
     * change, but the home tag, which all dashboards are built on.
     */
    public function isDeletable(): bool
    {
        return $this->id !== 0 && $this->isChangeable();
    }

    /**
     * This row, or a 403 response when the visitor may not change it.
     */
    public function changeableOrFail(): static
    {
        abort_unless($this->isChangeable(), Response::HTTP_FORBIDDEN);

        return $this;
    }

    /**
     * This row, or a 403 response when the visitor may not delete it.
     */
    public function deletableOrFail(): static
    {
        abort_unless($this->isDeletable(), Response::HTTP_FORBIDDEN);

        return $this;
    }

    public static function checkConfig($config)
    {
        // die(print_r($config));
        if (empty($config)) {
            $config = null;
        } else {
            $config = json_encode($config);
        }

        return $config;
    }

    public function tags()
    {
        $id = $this->id;
        $tags = ItemTag::select('tag_id')->where('item_id', $id)->pluck('tag_id')->toArray();
        // A tile carries the addresses of its tags, so only those that open
        $tagdetails = self::select('id', 'title', 'url', 'pinned')->whereIn('id', $tags)
            ->openTo(request())->get();

        return $tagdetails;
    }

    protected function title(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value) => ($value === 'app.dashboard' ? __('app.dashboard') : $value),
        );
    }

    /**
     * Only ever a hex colour, or blank when none is set. Rows saved before
     * colours were checked can hold anything: an app then gets the default, and
     * a tag none, as its colour can be that of text on the background.
     */
    protected function colour(): Attribute
    {
        return Attribute::make(
            get: function (?string $value) {
                if (blank($value) || preg_match('/^#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/iD', $value)) {
                    return $value;
                }

                return (int) $this->type === 1 ? null : self::DEFAULT_COLOUR;
            },
        );
    }

    protected function tagUrl(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes) => ($attributes['id'] === 0 ? '0-dash' : $attributes['url']),
        );
    }

    /**
     * The CSS classes the taglist filters tiles by, one for each tag the
     * visitor is shown.
     */
    public function getTagClass(): string
    {
        $tags = $this->tags();
        $slugs = [];

        foreach ($tags as $tag) {
            if (! $tag->isShownToVisitor()) {
                continue;
            }
            if ($tag->id === 0) {
                $tag->url = '0-dash';
            }
            if ($tag->url) {
                $slugs[] = 'tag-'.$tag->url;
            }
        }

        return implode(' ', $slugs);
    }

    public function getTagList(): string
    {
        $tags = $this->tags();
        $titles = [];
        // print_r($tags);
        foreach ($tags as $tag) {
            if ($tag->title) {
                $titles[] = $tag->title;
            }
        }

        return implode(', ', $titles);
    }

    public function parents(): BelongsToMany
    {
        return $this->belongsToMany(Item::class, 'item_tag', 'item_id', 'tag_id');
    }

    public function children(): BelongsToMany
    {
        return $this->belongsToMany(Item::class, 'item_tag', 'tag_id', 'item_id');
    }

    /**
     * Where the tile links to. Items saved before addresses were checked can
     * hold one that runs script, which is left out: the tile then opens
     * Heimdall itself.
     *
     * @return \Illuminate\Contracts\Foundation\Application|UrlGenerator|mixed|string
     */
    public function getLinkAttribute()
    {
        if ((int) $this->type === 1) {
            return url('tag/'.$this->url);
        } else {
            return isScriptUrl((string) $this->url) ? '#' : $this->url;
        }
    }

    public function getDroppableAttribute(): string
    {
        if ((int) $this->type === 1) {
            return ' droppable';
        } else {
            return '';
        }
    }

    /** The tile icon URL, or the default Heimdall icon when there is none */
    public function getIconUrlAttribute(): string
    {
        return $this->icon
            ? asset('/storage/'.str_replace('supportedapps', 'icons', $this->icon))
            : asset('/img/heimdall-icon-small.png');
    }

    public function getLinkTargetAttribute(): string
    {
        return (int) $this->type === 1 ? '' : \getLinkTargetAttribute();
    }

    public function getLinkIconAttribute(): string
    {
        if ((int) $this->type === 1) {
            return 'fa-tag';
        } else {
            return 'fa-arrow-alt-to-right';
        }
    }

    public function getLinkTypeAttribute(): string
    {
        if ((int) $this->type === 1) {
            return 'tags';
        } else {
            return 'items';
        }
    }

    /**
     * @param $class
     * @return false|mixed|string
     */
    public static function nameFromClass($class)
    {
        $explode = explode('\\', $class);
        $name = end($explode);

        return $name;
    }

    /**
     * @param $query
     * @param $type
     * @return mixed
     */
    public function scopeOfType($query, $type)
    {
        switch ($type) {
            case 'item':
                $typeid = 0;
                break;
            case 'tag':
                $typeid = 1;
                break;
        }

        return $query->where('type', $typeid);
    }

    public function enhanced(): bool
    {
        /*if(isset($this->class) && !empty($this->class)) {
            $app = new $this->class;
        } else {
            return false;
        }
        return (bool)($app instanceof \App\EnhancedApps);*/
        return $this->description !== null;
    }

    /**
     * Whether an item's class is that of a supported app of the given kind.
     * Any other class must not be created, so check before "new".
     *
     * @param mixed $class
     * @param class-string $kind The interface or class it has to be a kind of
     * @param bool $autoload Whether to load the app's file if it is not yet
     */
    public static function isAppClass($class, string $kind, bool $autoload = false): bool
    {
        // Early versions stored the class with a leading backslash
        return is_string($class)
            && str_starts_with(ltrim($class, '\\'), SupportedApps::class.'\\')
            && class_exists($class, $autoload)
            && is_subclass_of($class, $kind);
    }

    /**
     * Whether an item's class is that of an app with live stats, which loads
     * the app's file. Some apps, UniFi among them, have livestats() without
     * saying that they are an EnhancedApps.
     *
     * @param mixed $class
     */
    public static function hasLiveStats($class): bool
    {
        return self::isAppClass($class, EnhancedApps::class, autoload: true)
            || (self::isAppClass($class, SupportedApps::class, autoload: true) && method_exists($class, 'livestats'));
    }

    /**
     * @param $class
     */
    public static function isEnhanced($class): bool
    {
        return self::isAppClass($class, EnhancedApps::class);
    }

    /**
     * @param $class
     * @return false|mixed
     */
    public static function isSearchProvider($class)
    {
        return self::isAppClass($class, SearchInterface::class) ? new $class : false;
    }

    public function enabled(): bool
    {
        if ($this->enhanced()) {
            $config = $this->getconfig();
            if ($config) {
                return (bool) $config->enabled;
            }
        }

        return false;
    }

    /**
     * Whether the saved config has a password. Looks at what is in the database,
     * so it still tells after the password was blanked on this instance.
     */
    public function hasStoredPassword(): bool
    {
        $config = json_decode((string) $this->getRawOriginal('description'));

        return ($config->password ?? '') !== '';
    }

    /**
     * @return mixed|stdClass
     */
    public function getconfig()
    {
        // $explode = explode('\\', $this->class);

        if (! isset($this->description) || empty($this->description)) {
            $config = new stdClass;
            // $config->name = end($explode);
            $config->enabled = false;
            $config->override_url = null;
            $config->apikey = null;

            return $config;
        }

        $config = json_decode($this->description);

        // $config->name = end($explode);

        $config->url = $this->url;
        if (isset($config->override_url) && ! empty($config->override_url)) {
            $config->url = $config->override_url;
        } else {
            $config->override_url = null;
        }

        return $config;
    }

    /**
     * Whether the item is for the given app. Items from before app ids only
     * have a class, which used to be stored with a leading backslash. With
     * neither, there is no telling which app it was for.
     *
     * @param  object|null  $app  as Application::single() returns it
     */
    public function isForApp(?object $app): bool
    {
        return $app !== null && (
            ($this->appid !== null && $this->appid === $app->appid) ||
            ($this->class !== null && ltrim($this->class, '\\') === $app->class)
        );
    }

    /**
     * Blank the stored password on this instance, for showing the item in a
     * form. The key stays, as the config views of some apps read it.
     */
    public function hidePassword(): void
    {
        $config = json_decode((string) $this->description);
        if (isset($config->password)) {
            $config->password = null;
            $this->description = json_encode($config);
        }
    }

    /**
     * Fill in a password left blank in a submitted config with the stored one,
     * which may only be used for the same app, at the same server.
     *
     * @param  object|null  $app  as Application::single() returns it
     * @param  string|null  ...$addresses  every address the app is given
     * @return bool  false when there is a stored password that may not be used
     */
    public function fillPassword(array &$config, ?object $app, ?string ...$addresses): bool
    {
        // The form's script shows stars for a password that it was not given
        if (($config['password'] ?? null) === '*****') {
            $config['password'] = null;
        }
        if (! array_key_exists('password', $config) || $config['password'] !== null) {
            return true;
        }

        $stored = json_decode((string) $this->description);
        $password = $stored->password ?? null;
        if ($password === null || $password === '') {
            return true;
        }

        if (! $this->isForApp($app)) {
            return false;
        }

        // Some apps build their address from the user name as well, so a new
        // one must not hold a character that separates the parts of an address.
        $username = $config['username'] ?? null;
        if (is_string($username) &&
            $username !== ($stored->username ?? null) &&
            strpbrk($username, '/?#') !== false
        ) {
            return false;
        }

        $server = (string) $this->getconfig()->url;
        foreach ($addresses as $address) {
            if (! self::isSameServer($server, (string) $address)) {
                return false;
            }
        }

        $config['password'] = $password;

        return true;
    }

    /**
     * Whether two addresses have the same scheme, host and port. Ones that
     * cannot be compared only count as the same when they are identical.
     */
    private static function isSameServer(string $first, string $second): bool
    {
        [$first, $second] = [trim($first), trim($second)];
        if ($first === $second) {
            return true;
        }

        $uris = [];
        foreach ([$first, $second] as $address) {
            // Without a scheme ("nas:8080", "nas/app"), Guzzle and curl use http
            if (preg_match('~^[^/?#:]+(:\d+)?([/?#]|$)~', $address)) {
                $address = 'http://'.$address;
            }

            try {
                $uri = new Uri($address);
            } catch (MalformedUriException) {
                return false;
            }
            if ($uri->getScheme() === '' || $uri->getHost() === '') {
                return false;
            }
            $uris[] = $uri;
        }

        return ! UriComparator::isCrossOrigin(...$uris);
    }

    /**
     * @param $class
     */
    public static function applicationDetails($class): ?Application
    {
        if (! empty($class)) {
            $name = self::nameFromClass($class);
            $application = Application::where('name', $name)->first();
            if ($application) {
                return $application;
            }
        }

        return null;
    }

    /**
     * @param $class
     */
    public static function getApplicationDescription($class): string
    {
        $details = self::applicationDetails($class);
        if ($details !== null) {
            return $details->description.' - '.$details->license;
        }

        return '';
    }

    /**
     * Get the user that owns the item.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
