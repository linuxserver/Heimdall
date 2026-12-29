{{-- For a site behind a reverse proxy that is missing from TRUSTED_PROXIES. The
     browser has then blocked the styles and scripts, so this has to do without.
     Not in a .message-container, which fades out. --}}
@if(linksLoseHttps(request()))
<?php
// Where people log in they have not shown who they are, so they are not told
// the address. It is the one that connected, never one from a header. Roles
// mode has no login form.
$logging_in = Auth::guest() && ! config('app.auth_roles_enable') && ($auth_page || Route::is('user.select'));
$is_admin = \App\Item::visitorIsAdmin() && $current_user?->isOpenToVisitor();
?>
@if($logging_in || $is_admin)
<div id="proxy-notice" class="alert alert-danger">
    <div>
        <p><strong>{{ __('app.proxy.title') }}</strong></p>
        <p>{{ __('app.proxy.text') }}</p>
        <p>{{ $logging_in ? __('app.proxy.login') : __('app.proxy.address', ['address' => request()->server('REMOTE_ADDR')]) }}</p>
        <p><a href="https://github.com/linuxserver/Heimdall#trusted-proxies">{{ __('app.proxy.readme') }}</a></p>
    </div>
</div>
@endif
@endif
