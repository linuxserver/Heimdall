@php($crumbs = \App\Breadcrumbs::forRequest(request()))
{{-- A div, not <nav>: "#app nav" styles every nav as the off-canvas pin list. --}}
<div id="breadcrumbs" class="breadcrumbs" role="navigation" aria-label="{{ __('app.breadcrumb.label') }}">
    <ol>
        @foreach($crumbs as $crumb)
        <li>
            @if($crumb['url'])
            <a href="{{ $crumb['url'] }}">@if($crumb['icon'])<i class="fas fa-{{ $crumb['icon'] }}"></i>@endif<span>{{ $crumb['label'] }}</span></a>
            @else
            <span class="current" aria-current="page">@if($crumb['icon'])<i class="fas fa-{{ $crumb['icon'] }}"></i>@endif<span>{{ $crumb['label'] }}</span></span>
            @endif
        </li>
        @endforeach
    </ol>
</div>
