@extends('layouts.app')

@section('content')

    {{ html()->modelForm($setting, 'PATCH', route('settings.edit', $setting->id))->acceptsFiles()->open() }}
    @include('settings.form')
    {{ html()->closeModelForm() }}
    @if($setting->type === 'image')
    {{ html()->form('POST', route('settings.clear', $setting->id))->id('setting-clear')->open() }}{{ html()->form()->close() }}
    @endif

@endsection