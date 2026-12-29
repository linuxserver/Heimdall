@extends('layouts.users')

@section('content')
@if(!$app['config']->get('app.auth_roles_enable', false))
<div class="userlist">
@foreach($users as $user)
    {{-- Leaving a login takes a form; without one a link will do, which can be bookmarked. --}}
    @auth
    <form method="POST" action="{{ route('user.switch', [$user->id]) }}">
        {{ csrf_field() }}
        <button type="submit" class="user">
    @else
    <a class="user" href="{{ route('user.set', [$user->id]) }}">
    @endauth
        @if($user->avatar)
        <img class="user-img" src="{{ asset('/storage/'.$user->avatar) }}" />
        @else
        <img class="user-img" src="{{ asset('/img/heimdall-icon-small.png') }}" />
        @endif
        {{ $user->username }}
    @auth
        </button>
    </form>
    @else
    </a>
    @endauth
@endforeach
</div>
@else
<section class="module-container">
<header>
    <div class="section-title">
        {{ __('app.disabled_feature') }}
    </div>
</header>
</section>
@endif

@endsection
