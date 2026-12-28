@extends('layouts.app')

@section('content')
    @include('partials.taglist')
    @include('partials.search')

    {{-- A category with nothing pinned in it is for the user only. Not left to the controller, as the web
         server's login is only taken on when a page is output. --}}
    @if(isset($categories) && ! $current_user?->isOpenToVisitor())
        @php($categories = $categories->filter(fn ($category) => $category->children->isNotEmpty()))
    @endif

    @if((isset($apps) && $apps->first()) || (isset($categories) && $categories->first()))
        @include('sortable')        
    @else
    <div class="message-container2">
            <div class="alert alert-danger">
                    {{-- Both links lead to admin controls, which refuse anyone else. --}}
                    @if($enable_auth_admin_controls)
                    <p>{!! __('app.dash.no_apps', 
                        [
                            'link1' => '<a href="'.route('items.create', []).'">'.__('app.dash.link1').'</a>', 
                            'link2' => '<a id="pin-item" href="">'.__('app.dash.link2').'</a>'
                        ]) !!}</p>
                    @else
                    <p>{{ __('app.dash.no_apps_visitor') }}</p>
                    @endif
                    </div>
                    
    </div>
        <div id="sortable">
        @include('add')
        </div>
    @endif


@endsection