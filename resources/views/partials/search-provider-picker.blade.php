{{-- The plain select stays in the form for submitting and the tile filter;
     the styled menu below drives it and adds the pin buttons. --}}
<select name="provider" class="provider-native" tabindex="-1" aria-hidden="true">
    @foreach($providers as $key => $provider)
    <option value="{{ $key }}"@if((string) $key === $selected) selected="selected"@endif>{{ $provider['name'] }}</option>
    @endforeach
</select>
<div class="provider-picker" data-tag="{{ $tag }}" data-scope="{{ $scope }}"
    @if($canPin) data-pin-url="{{ route('search.pin') }}" data-csrf="{{ csrf_token() }}"@endif>
    <button type="button" class="provider-toggle" aria-haspopup="listbox" aria-expanded="false"
        aria-label="{{ __('app.settings.search_provider') }}">
        <span class="provider-current">{{ $current }}</span><span class="provider-caret" aria-hidden="true"></span>
    </button>
    <ul class="provider-menu" role="listbox">
        @if($canPin)
        <li class="provider-menu-hint" role="presentation">
            <i class="fas fa-thumbtack"></i>
            {{ $scope === 'folder' ? __('app.search.pin_hint_folder') : __('app.search.pin_hint_global') }}
        </li>
        @endif
        @foreach($providers as $key => $provider)
        @php
            $isSelected = (string) $key === $selected;
            $isPinned = (string) $key === (string) $pinned;
        @endphp
        <li role="option" class="{{ trim(($isSelected ? 'selected' : '').' '.($isPinned ? 'pinned' : '')) }}"
            data-value="{{ $key }}" aria-selected="{{ $isSelected ? 'true' : 'false' }}" tabindex="-1">
            <span class="provider-name">{{ $provider['name'] }}</span>
            @if($canPin)
            <button type="button" class="provider-pin" tabindex="-1" aria-pressed="{{ $isPinned ? 'true' : 'false' }}"
                title="{{ __('app.search.pin') }}"
                aria-label="{{ __('app.search.pin_provider', ['provider' => $provider['name']]) }}">
                <i class="fas fa-thumbtack"></i>
            </button>
            @endif
        </li>
        @endforeach
    </ul>
</div>
