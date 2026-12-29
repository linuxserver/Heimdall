<?php

namespace Tests\Feature;

use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The session keeps the id of the user whose dashboard a visitor sees.
 * Changes made to that user since then apply to the session at once.
 */
class CurrentUserTest extends TestCase
{
    use RefreshDatabase;

    private const AUTOLOGIN = '5b0a1f5e-6d0a-4c53-8a50-0d9d6a1f0c11';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    /**
     * Open a session as the user, then change the row without going through
     * the model, so that nothing but the next request can notice.
     */
    private function changeAfterSessionStarted(User $user, array $changes): void
    {
        $this->withSession(['current_user_id' => $user->id]);

        DB::table('users')->where('id', $user->id)->update($changes);
    }

    /**
     * A session as earlier versions stored it, holding a copy of the user.
     */
    private function openSessionFromBeforeTheUpgrade(User $user): void
    {
        $this->withSession(['current_user' => unserialize(serialize($user))]);
        $this->assertInstanceOf(User::class, session('current_user'));
    }

    public static function privatePages(): array
    {
        return [
            'users' => ['/users'],
            'user form' => ['/users/1/edit'],
            'settings' => ['/settings'],
            'new item' => ['/items/create'],
            'backup' => ['/export/backup'],
        ];
    }

    #[DataProvider('privatePages')]
    public function test_a_session_from_before_the_password_has_to_log_in(string $uri): void
    {
        $this->withSession(['current_user_id' => 1])->get($uri)->assertOk();

        $this->changeAfterSessionStarted(User::find(1), ['password' => Hash::make('secret')]);

        $this->get($uri)->assertRedirect(route('login'));
    }

    #[DataProvider('privatePages')]
    public function test_a_passwordless_user_needs_no_login(string $uri): void
    {
        $this->changeAfterSessionStarted(User::find(1), ['email' => 'new@example.com']);

        $this->get($uri)->assertOk();
    }

    #[DataProvider('privatePages')]
    public function test_a_logged_in_user_keeps_access_when_a_password_is_set(string $uri): void
    {
        $this->changeAfterSessionStarted(User::find(1), ['password' => Hash::make('secret')]);

        $this->actingAs(User::find(1))->get($uri)->assertOk();
    }

    public function test_turning_the_public_dashboard_off_applies_to_open_sessions(): void
    {
        $user = User::find(1);
        $user->forceFill(['password' => Hash::make('secret'), 'public_front' => 1])->save();
        $this->withSession(['current_user_id' => $user->id])->get('/')->assertOk();

        $this->changeAfterSessionStarted(User::find(1), ['public_front' => 0]);

        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_a_session_of_a_deleted_user_falls_back_to_the_default_user(): void
    {
        $user = User::factory()->create(['password' => null]);
        $this->withSession(['current_user_id' => $user->id])->get('/')->assertOk()->assertSee($user->username);

        DB::table('users')->where('id', $user->id)->delete();
        $this->assertSame($user->id, session('current_user_id'));

        $this->get('/')->assertOk()->assertDontSee($user->username);

        $this->assertSame(1, session('current_user_id'));
    }

    public function test_a_session_from_before_the_upgrade_keeps_its_user(): void
    {
        $user = User::factory()->create(['password' => null]);
        $this->openSessionFromBeforeTheUpgrade($user);
        DB::table('users')->where('id', $user->id)->update(['username' => 'renamed']);

        $this->get('/')->assertOk()->assertSee('renamed');

        $this->assertSame($user->id, session('current_user_id'));
        $this->assertFalse(session()->exists('current_user'));

        // Without the copy the session is as good
        $this->get('/')->assertOk()->assertSee('renamed');
    }

    /**
     * Every request asks for the default user before its session is loaded, to
     * read the language setting.
     */
    public function test_a_session_from_before_the_upgrade_drops_its_copy_of_the_default_user(): void
    {
        $this->assertSame(1, User::currentUser()->id);
        $this->openSessionFromBeforeTheUpgrade(User::find(1));

        $this->assertSame(1, User::currentUser()->id);

        $this->assertSame(1, session('current_user_id'));
        $this->assertFalse(session()->exists('current_user'));
    }

    public static function choicesAfterTheUpgrade(): array
    {
        return [
            'user list' => ['/userselect/{user}'],
            'autologin link' => ['/autologin/'.self::AUTOLOGIN],
        ];
    }

    #[DataProvider('choicesAfterTheUpgrade')]
    public function test_a_choice_replaces_the_user_of_a_session_from_before_the_upgrade(string $uri): void
    {
        $user = User::factory()->create(['password' => null, 'autologin' => self::AUTOLOGIN]);
        $this->openSessionFromBeforeTheUpgrade(User::find(1));

        $this->get(str_replace('{user}', $user->id, $uri))->assertRedirect(route('dash'));
        $this->get('/')->assertOk()->assertSee($user->username);

        $this->assertSame($user->id, session('current_user_id'));
        $this->assertFalse(session()->exists('current_user'));
    }

    /**
     * After a downgrade and another upgrade, where the earlier version has
     * switched to another user in between.
     */
    public function test_a_copy_beside_the_id_is_the_later_choice(): void
    {
        $user = User::factory()->create(['password' => null]);
        $this->openSessionFromBeforeTheUpgrade($user);
        $this->withSession(['current_user_id' => 1]);

        $this->get('/')->assertOk()->assertSee($user->username);

        $this->assertSame($user->id, session('current_user_id'));
        $this->assertFalse(session()->exists('current_user'));
    }

    #[DataProvider('privatePages')]
    public function test_a_session_from_before_the_upgrade_has_to_log_in_once_there_is_a_password(string $uri): void
    {
        $this->openSessionFromBeforeTheUpgrade(User::find(1));
        $this->assertNull(session('current_user')->password);
        DB::table('users')->where('id', 1)->update(['password' => Hash::make('secret')]);

        $this->get($uri)->assertRedirect(route('login'));
    }

    public function test_a_session_from_before_the_upgrade_of_a_deleted_user_falls_back_to_the_default_user(): void
    {
        $user = User::factory()->create(['password' => null]);
        $this->openSessionFromBeforeTheUpgrade($user);
        DB::table('users')->where('id', $user->id)->delete();

        $this->get('/')->assertOk()->assertDontSee($user->username);

        $this->assertSame(1, session('current_user_id'));
    }

    /**
     * Every way a user gets into the session, as [uri, server variables].
     */
    public static function waysToPickAUser(): array
    {
        return [
            'user list' => ['/userselect/{user}', []],
            'autologin link' => ['/autologin/'.self::AUTOLOGIN, []],
            'REMOTE_USER' => ['/login', ['REMOTE_USER' => 'member']],
            'Basic' => ['/login', ['PHP_AUTH_USER' => 'member', 'PHP_AUTH_PW' => 'secret']],
        ];
    }

    #[DataProvider('waysToPickAUser')]
    public function test_the_session_holds_the_id_and_nothing_else_of_the_user(string $uri, array $server): void
    {
        $user = User::factory()->create([
            'username' => 'member',
            'password' => Hash::make('secret'),
            'autologin' => self::AUTOLOGIN,
        ]);

        $this->withServerVariables($server)->get(str_replace('{user}', $user->id, $uri));

        $this->assertSame($user->id, session('current_user_id'));
        // v2.8.9 takes its default user without this key, and fails on an id in it
        $this->assertFalse(session()->exists('current_user'));
        // The address asked for last is kept too, and may be the link itself
        $stored = serialize(session()->except(['_previous']));
        $this->assertStringNotContainsString('App\User', $stored);
        $this->assertStringNotContainsString(self::AUTOLOGIN, $stored);
        $this->assertStringNotContainsString($user->password, $stored);
    }

    public function test_a_user_as_json_leaves_out_what_logs_them_in(): void
    {
        $user = User::factory()->create(['password' => 'hash', 'autologin' => self::AUTOLOGIN]);
        $user->forceFill(['remember_token' => 'token'])->save();

        $shown = $user->fresh()->toArray();

        $this->assertSame($user->username, $shown['username']);
        $this->assertSame([], array_intersect(['password', 'remember_token', 'autologin'], array_keys($shown)));
    }

    public function test_a_change_within_the_request_is_seen(): void
    {
        $this->withSession(['current_user_id' => 1]);
        $this->assertNull(User::currentUser()->password);

        // A second instance, as route-model binding gives a controller
        User::find(1)->forceFill(['password' => 'hash'])->save();

        $this->assertSame('hash', User::currentUser()->password);
    }

    public function test_deleting_the_user_within_the_request_is_seen(): void
    {
        $user = User::factory()->create();
        $this->withSession(['current_user_id' => $user->id]);
        $this->assertSame($user->id, User::currentUser()->id);

        User::find($user->id)->delete();

        $this->assertSame(1, User::currentUser()->id);
    }

    public function test_switching_user_within_the_request_is_seen(): void
    {
        $other = User::factory()->create();
        $this->withSession(['current_user_id' => 1]);
        $this->assertSame(1, User::currentUser()->id);

        session(['current_user_id' => $other->id]);

        $this->assertSame($other->id, User::currentUser()->id);
    }

    public function test_the_user_is_read_once_per_request(): void
    {
        $this->withSession(['current_user_id' => 1]);

        DB::enableQueryLog();
        User::currentUser();
        User::currentUser();

        $this->assertCount(1, DB::getQueryLog());
    }
}
