@extends('layouts.app')

@section('content')
        <section class="module-container">
            @if($enable_auth_admin_controls)
            <header>
                <div class="section-title">
                    {{ __('app.apps.app_list') }}
                    @if( isset($trash) && $trash->count() > 0 )
                        <a class="trashed" href="{{ route('items.index', ['trash' => true]) }}">{{ __('app.apps.view_trash') }} ({{ $trash->count() }})</a>
                    @endif

                </div>
                <div class="module-actions">
                    <button type="submit" form="download-apps" class="button"><i class="fa fa-cloud-download"></i><span>{{ __('app.buttons.downloadapps') }}</span></button>
                    <a href="{{ route('items.create', []) }}" title="" class="button"><i class="fa fa-plus"></i><span>{{ __('app.buttons.add') }}</span></a>
                    <a href="{{ route('dash', []) }}" class="button"><i class="fa fa-ban"></i><span>{{ __('app.buttons.cancel') }}</span></a>
                </div>
            </header>
            {{ html()->form('POST', route('applist'))->id('download-apps')->open() }}{{ html()->form()->close() }}

            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>{{ __('app.title') }}</th>
                        <th>{{ __('app.url') }}</th>
                        <th>{{ __('app.apps.tags') }}</th>
                        <th class="text-center" width="100">{{ __('app.settings.edit') }}</th>
                        <th class="text-center" width="100">{{ __('app.delete') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @if($apps->first())
                        @foreach($apps as $app)
                            <tr>
                                <td>{{ $app->title }}</td>
                                <td><a rel="noopener noreferrer" href="{{ $app->link }}">{{ $app->url }}</a></td>
                                <td>{{ $app->getTagList() }}</td>
                                <td class="text-center">
                                        @if($app->isChangeable())
                                        <a{{ $app->target }} href="{!! route('items.edit', [$app->id]) !!}" title="{{ __('app.settings.edit') }} {{ $app->title }}"><i class="fas fa-edit"></i></a>
                                        @endif
                                </td>
                                <td class="text-center">
                                        @if($app->isDeletable())
                                        {{ html()->form('DELETE', route('items.destroy', $app->id))->style('display:inline')->open() }}
                                        <button class="link" type="submit"><i class="fa fa-trash-alt"></i></button>
                                        {{ html()->form()->close() }}
                                        @endif
                                </td>
                            </tr>
                        @endforeach
                    @else
                        <tr>
                            <td colspan="5" class="form-error text-center">
                                <strong>{{ __('app.settings.no_items') }}</strong>
                            </td>
                        </tr>
                    @endif

                
                </tbody>
            </table>
            @else
            <header>
                <div class="section-title">
                    {{ __('app.unauthorized_for_form') }}
                </div>
            </header>
            @endif
        </section>


@endsection