<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\LoginAttempts;
use App\User;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class LoginController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Login Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles authenticating users for the application and
    | redirecting them to your home screen. The controller uses a trait
    | to conveniently provide its functionality to your applications.
    |
    */

    use AuthenticatesUsers;

    /**
     * Where to redirect users after login.
     *
     * @var string
     */
    protected string $redirectTo = '/';

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        Session::put('backUrl', URL::previous());
        $this->middleware('guest')->except(['logout','autologin']);
    }

    public function username(): string
    {
        return 'username';
    }

    /**
     * Handle a login request to the application.
     *
     *
     * @throws ValidationException
     */
    public function login(Request $request): Response
    {
        $current_user = User::currentUser();
        $request->merge(['username' => $current_user->username, 'remember' => true]);
        //die(print_r($request->all()));
        $this->validateLogin($request);

        // Counted before the password is checked; sendLoginResponse() clears it.
        if (! LoginAttempts::allow($this->throttleKey($request))) {
            $this->fireLockoutEvent($request);

            return $this->sendLockoutResponse($request);
        }

        if ($this->attemptLogin($request)) {
            return $this->sendLoginResponse($request);
        }

        return $this->sendFailedLoginResponse($request);
    }

    /**
     * Keyed per user, not per IP; see LoginAttempts. The id, like the
     * Basic-auth key, so case variants or a long username cannot change it.
     */
    protected function throttleKey(Request $request): string
    {
        return 'login-form|'.User::currentUser()->getKey();
    }

    protected function clearLoginAttempts(Request $request): void
    {
        LoginAttempts::clear($this->throttleKey($request));
    }

    public function index()
    {
    }

    public function setUser(User $user): RedirectResponse
    {
        Auth::logout();
        $user->makeCurrent();

        return redirect()->route('dash');
    }

    /**
     * Log out on this device only, as switching to another user does.
     */
    public function logout(Request $request): RedirectResponse
    {
        Auth::logoutCurrentDevice();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Whom to log in as next is for the user list to ask, which roles mode
        // does not have
        return redirect()->route(config('app.auth_roles_enable') ? 'dash' : 'user.select');
    }

    /**
     * @param $uuid
     */
    public function autologin($uuid): RedirectResponse
    {
        $user = User::where('autologin', $uuid)->first();

        if (!$user) {
            return redirect()->route('dash');
        }

        Auth::login($user, true);

        $user->makeCurrent();

        return redirect()->route('dash');
    }

    /**
     * Show the application's login form.
     *
     * @return Application|Factory|View
     */
    public function showLoginForm(): \Illuminate\View\View
    {
        return view('auth.login');
    }

    /**
     * @param $user
     */
    protected function authenticated(Request $request, $user): RedirectResponse
    {
        return back();
    }

    /**
     * @return mixed|string
     */
    public function redirectTo()
    {
        return Session::get('url.intended') ? Session::get('url.intended') : $this->redirectTo;
    }
}
