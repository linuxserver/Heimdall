@extends('layouts.users')

@section('content')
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
@if(\App\Services\ServerLogin::canLogOut(request()))
<form class="userlist" method="POST" action="{{ route('logout') }}">
    {{ csrf_field() }}
    <div>
        <button type="submit" class="btn">{{ __('app.user.log_out') }}</button>
    </div>
</form>
@endif
@endsection
