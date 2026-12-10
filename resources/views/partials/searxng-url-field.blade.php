{{-- Shown on the search provider settings page while SearXNG is chosen --}}
<div class="provider-extra" data-provider="searxng"@unless($visible) hidden @endunless>
    <label for="searxng_url">{{ __('app.settings.searxng_url') }} *</label>
    <input type="url" id="searxng_url" name="searxng_url" class="form-control"
        placeholder="https://searx.example.com" value="{{ $url }}"@if($visible) required @endif />
    <p class="provider-extra-help">{{ __('app.settings.searxng_url_help') }}</p>
</div>
