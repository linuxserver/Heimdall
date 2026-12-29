<div class="hd-modal" id="export-modal" hidden
    data-backup-url="{{ route('items.export.backup') }}"
    data-error="{{ __('app.backup.error_export') }}"
    data-error-session="{{ __('app.backup.error_export_session') }}">
    <div class="hd-modal-box" role="dialog" aria-modal="true" aria-labelledby="export-modal-title">
        <header>
            <h2 id="export-modal-title">{{ __('app.backup.export_title') }}</h2>
            <button type="button" class="hd-modal-close" data-close aria-label="{{ __('app.buttons.cancel') }}"><i class="fas fa-times"></i></button>
        </header>
        <p class="hd-modal-intro">{{ __('app.backup.export_intro') }}</p>
        <div class="hd-choices">
            <button type="button" class="hd-choice" data-export="json">
                <span class="hd-choice-icon"><i class="fas fa-file-arrow-down"></i></span>
                <span class="hd-choice-text">
                    <span class="hd-choice-title">{{ __('app.backup.export_data') }} <span class="hd-choice-ext">.json</span></span>
                    <span class="hd-choice-desc">{{ __('app.backup.export_data_desc') }}</span>
                </span>
            </button>
            <button type="button" class="hd-choice" data-export="zip">
                <span class="hd-choice-icon"><i class="fas fa-cloud-download"></i></span>
                <span class="hd-choice-text">
                    <span class="hd-choice-title">{{ __('app.backup.export_full') }} <span class="hd-choice-ext">.zip</span></span>
                    <span class="hd-choice-desc">{{ __('app.backup.export_full_desc') }}</span>
                </span>
            </button>
        </div>
    </div>
</div>
