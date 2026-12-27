<?php

namespace Tests\Feature;

use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The session keeps a copy of the user whose dashboard a visitor sees.
 * Changes made to that user since then apply to the session at once.
 */
class CurrentUserTest extends TestCase
{
    use RefreshDatabase;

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
        $this->withSession(['current_user' => $user]);
        $before = $user->getAttributes();

        DB::table('users')->where('id', $user->id)->update($changes);

        $this->assertSame($before, session('current_user')->getAttributes(), 'the session copy must be out of date');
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
        $this->withSession(['current_user' => User::find(1)])->get($uri)->assertOk();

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
        $this->withSession(['current_user' => $user])->get('/')->assertOk();

        $this->changeAfterSessionStarted(User::find(1), ['public_front' => 0]);

        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_a_session_of_a_deleted_user_falls_back_to_the_default_user(): void
    {
        $user = User::factory()->create(['password' => null]);
        $this->withSession(['current_user' => $user])->get('/')->assertOk()->assertSee($user->username);

        DB::table('users')->where('id', $user->id)->delete();
        $this->assertSame($user->id, session('current_user')->id);

        $this->get('/')->assertOk()->assertDontSee($user->username);

        $this->assertSame(1, session('current_user')->id);
    }

    public function test_a_change_within_the_request_is_seen(): void
    {
        $this->withSession(['current_user' => User::find(1)]);
        $this->assertNull(User::currentUser()->password);

        // A second instance, as route-model binding gives a controller
        User::find(1)->forceFill(['password' => 'hash'])->save();

        $this->assertSame('hash', User::currentUser()->password);
    }

    public function test_deleting_the_user_within_the_request_is_seen(): void
    {
        $user = User::factory()->create();
        $this->withSession(['current_user' => $user]);
        $this->assertSame($user->id, User::currentUser()->id);

        User::find($user->id)->delete();

        $this->assertSame(1, User::currentUser()->id);
    }

    public function test_switching_user_within_the_request_is_seen(): void
    {
        $other = User::factory()->create();
        $this->withSession(['current_user' => User::find(1)]);
        $this->assertSame(1, User::currentUser()->id);

        session(['current_user' => $other]);

        $this->assertSame($other->id, User::currentUser()->id);
    }

    public function test_the_user_is_read_once_per_request(): void
    {
        $this->withSession(['current_user' => User::find(1)]);

        DB::enableQueryLog();
        User::currentUser();
        User::currentUser();

        $this->assertCount(1, DB::getQueryLog());
    }
}
