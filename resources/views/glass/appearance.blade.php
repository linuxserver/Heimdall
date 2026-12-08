{{-- heimdall-gusgato: Appearance panel. Changes preview live on the dashboard; Save stores them for this user. --}}
<?php
    $desktop_url = $bg ? asset('storage/'.$bg) : '';
    $phone_url = $phone_bg ? asset('storage/'.$phone_bg) : '';
    $current_accent = $appearance->accentColour();
?>
<aside class="glass appearance" id="glass-appearance" aria-labelledby="appearance-title" hidden>
    <form id="appearance-form" data-url="{{ route('appearance.update') }}" novalidate
          data-desktop="{{ $desktop_url }}" data-phone="{{ $phone_url }}"
          data-accent="{{ $current_accent }}" data-dim="{{ $appearance->dim }}" data-blur="{{ $appearance->blur }}"
          data-focus-x="{{ $appearance->focus_x }}" data-focus-y="{{ $appearance->focus_y }}">
        <div class="appearance-head">
            <h2 id="appearance-title">Appearance</h2>
            <button type="button" class="appearance-close" id="appearance-close" aria-label="Close without saving">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
            </button>
        </div>
        <p class="appearance-note">Only you see these. Changes preview behind this panel until you save.</p>

        <fieldset class="appearance-group">
            <legend>Background</legend>
            <button type="button" class="appearance-preview" id="appearance-focus" aria-describedby="appearance-focus-help">
                <span class="appearance-preview-img" id="appearance-desktop-preview"></span>
                <span class="appearance-focus-dot" id="appearance-focus-dot" aria-hidden="true"></span>
                <span class="sr-only">Focus point</span>
            </button>
            <p class="appearance-help" id="appearance-focus-help">Tap the part of the picture that should stay in view on narrow screens. Arrow keys move it too.</p>
            <div class="appearance-row">
                <label class="glass-btn glass-btn-outline appearance-file">
                    <span>Choose picture</span>
                    <input type="file" id="appearance-desktop" accept="image/*" class="sr-only">
                </label>
                <button type="button" class="glass-btn glass-btn-outline" id="appearance-desktop-remove">Remove</button>
            </div>
        </fieldset>

        <fieldset class="appearance-group">
            <legend>Phone background <span class="appearance-optional">optional</span></legend>
            <div class="appearance-phone-row">
                <span class="appearance-phone-preview" id="appearance-phone-preview" aria-hidden="true"></span>
                <div class="appearance-stack">
                    <p class="appearance-help">Used on screens narrower than 768 px. Without one, the background above is used.</p>
                    <div class="appearance-row">
                        <label class="glass-btn glass-btn-outline appearance-file">
                            <span>Choose picture</span>
                            <input type="file" id="appearance-phone" accept="image/*" class="sr-only">
                        </label>
                        <button type="button" class="glass-btn glass-btn-outline" id="appearance-phone-remove">Remove</button>
                    </div>
                </div>
            </div>
        </fieldset>

        <fieldset class="appearance-group">
            <legend>Readability</legend>
            <label class="appearance-slider" for="appearance-dim">
                <span>Darken picture</span>
                <output id="appearance-dim-out" for="appearance-dim">{{ $appearance->dim }}%</output>
            </label>
            <input type="range" id="appearance-dim" min="0" max="80" step="1" value="{{ $appearance->dim }}">
            <label class="appearance-slider" for="appearance-blur">
                <span>Glass blur</span>
                <output id="appearance-blur-out" for="appearance-blur">{{ $appearance->blur }} px</output>
            </label>
            <input type="range" id="appearance-blur" min="0" max="40" step="1" value="{{ $appearance->blur }}">
        </fieldset>

        <fieldset class="appearance-group">
            <legend>Accent colour</legend>
            <div class="appearance-swatches" role="group" aria-label="Accent colours">
                <button type="button" class="appearance-swatch" id="appearance-suggested" hidden aria-pressed="false">
                    <span class="appearance-swatch-chip"></span><span>From picture</span>
                </button>
                @foreach(\App\Appearance::PRESETS as $preset)
                <button type="button" class="appearance-swatch" data-accent="{{ $preset }}" aria-pressed="{{ $preset === $current_accent ? 'true' : 'false' }}" aria-label="Accent {{ $preset }}">
                    <span class="appearance-swatch-chip" style="background: {{ $preset }}"></span>
                </button>
                @endforeach
                <label class="appearance-swatch appearance-custom">
                    <input type="color" id="appearance-accent" value="{{ strtolower($current_accent) }}">
                    <span>Custom</span>
                </label>
            </div>
        </fieldset>

        <p class="appearance-status" id="appearance-status" role="status" aria-live="polite"></p>
        <div class="appearance-actions">
            <button type="button" class="glass-btn glass-btn-outline" id="appearance-cancel">Cancel</button>
            <button type="submit" class="glass-btn glass-btn-accent" id="appearance-save">Save</button>
        </div>
    </form>
</aside>
