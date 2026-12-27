<?php

namespace App;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Auth;

// @codingStandardsIgnoreStart
/**
 * App\User
 *
 * @property int $id
 * @property string $username
 * @property string $email
 * @property string|null $avatar
 * @property string|null $password
 * @property string|null $autologin
 * @property int $public_front
 * @property string|null $remember_token
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Item[] $items
 * @property-read int|null $items_count
 * @property-read \Illuminate\Notifications\DatabaseNotificationCollection|\Illuminate\Notifications\DatabaseNotification[] $notifications
 * @property-read int|null $notifications_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Setting[] $settings
 * @property-read int|null $settings_count
 * @method static \Illuminate\Database\Eloquent\Builder|User newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|User newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|User query()
 * @method static \Illuminate\Database\Eloquent\Builder|User whereAutologin($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereAvatar($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereEmail($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User wherePassword($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User wherePublicFront($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereRememberToken($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereUsername($value)
 * @mixin \Eloquent
 */
// @codingStandardsIgnoreEnd
class User extends Authenticatable
{
    use Notifiable;

    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'username', 'email', 'password',
    ];

    /**
     * The attributes that should be hidden for arrays.
     *
     * @var array
     */
    protected $hidden = [
        'password', 'remember_token',
    ];

    /**
     * Request attribute holding the user currentUser() has already loaded.
     */
    private const CURRENT_USER = 'heimdall.current_user';

    protected static function booted(): void
    {
        // Any instance of the row may have been the one written.
        $forget = fn () => request()->attributes->remove(self::CURRENT_USER);

        static::saved($forget);
        static::deleted($forget);
    }

    /**
     * @return mixed
     */
    public function getId()
    {
        return $this->id;
    }

    /**
     * Whether the current visitor may use this user's private pages: the user
     * has no password, or the visitor is logged in as them. The "allowed"
     * middleware and the views that must match it both use this.
     */
    public function isOpenToVisitor(): bool
    {
        if (empty($this->password)) {
            return true;
        }

        return Auth::check() && Auth::user()->id === $this->getId();
    }

    /**
     * Get the items for the user.
     */
    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
    }

    /**
     * The settings that belong to the user.
     */
    public function settings(): BelongsToMany
    {
        return $this->belongsToMany(Setting::class)->withPivot('uservalue');
    }

    /**
     * The user whose dashboard this visitor sees: the one held in the session,
     * or the guest default. A visitor need not be logged in as them; see
     * isOpenToVisitor().
     *
     * The session's copy is as old as the session, so only its id is used and
     * the row is read again, once per request: a page asks for this user with
     * every item query and setting. A user deleted since then counts as none.
     */
    public static function currentUser()
    {
        $stored = session('current_user');

        $loaded = request()->attributes->get(self::CURRENT_USER);
        if ($stored && $loaded?->is($stored)) {
            return $loaded;
        }

        $user = $stored ? self::find($stored->getKey()) : null;
        $user ??= self::where('public_front', true)->first() ?? self::first();

        session(['current_user' => $user]);
        request()->attributes->set(self::CURRENT_USER, $user);

        return $user;
    }
}
