<?php $hour = (int) now()->format('G'); ?>
<div class="clock" data-clock data-name="{{ $current_user->username }}">
    <p class="clock-date" data-clock-date>{{ now()->format('l, F j') }}</p>
    <p class="clock-time" data-clock-time>{{ now()->format('g:i') }}</p>
    <h1 class="clock-greeting" data-clock-greeting>{{ $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening') }}, {{ $current_user->username }}</h1>
</div>
