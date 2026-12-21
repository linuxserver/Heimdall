@extends('layouts.app')

@section('content')

    <section class="module-container">
        @if($enable_auth_admin_controls)
        <header>
            <div class="section-title">{{ __('app.import') }}</div>
            <div class="module-actions">
                <button type="button" class="button import-button"><i class="fa fa-save"></i><span>{{ __('import') }}</span></button>
                <a href="{{ route('settings.index', []) }}" class="button"><i class="fa fa-ban"></i><span>{{ __('app.buttons.cancel') }}</span></a>
            </div>
        </header>
        <div class="create">
            {!! csrf_field() !!}

            <label class="import-dropzone">
                <input name="import" type="file" accept=".json,.zip,application/json,application/zip">
                <i class="fas fa-file-arrow-up"></i>
                <span class="import-dropzone-title">{{ __('app.backup.choose_file') }}</span>
                <span class="import-dropzone-hint">{{ __('app.backup.choose_file_hint') }}</span>
            </label>
            <div class="import-results">
                <ul class="import-status" style="display: block">
                </ul>
            </div>
        </div>
        <footer>
            <div class="section-title">&nbsp;</div>
            <div class="module-actions">
                <button type="button" class="button import-button"><i class="fa fa-save"></i><span>{{ __('import') }}</span></button>
                <a href="{{ route('settings.index', []) }}" class="button"><i class="fa fa-ban"></i><span>{{ __('app.buttons.cancel') }}</span></a>
            </div>
        </footer>

        <div class="hd-modal" id="import-modal" hidden
            data-backup-url="{{ route('items.import.backup') }}"
            data-label-json="{{ __('app.backup.detected_json') }}"
            data-label-zip="{{ __('app.backup.detected_zip') }}"
            data-label-unknown="{{ __('app.backup.detected_unknown') }}"
            data-error-type="{{ __('app.backup.error_type') }}"
            data-error-json="{{ __('app.backup.error_json') }}"
            data-error-zip="{{ __('app.backup.error_not_zip') }}"
            data-no-icons="{{ __('app.backup.no_icons') }}">
            <div class="hd-modal-box" role="dialog" aria-modal="true" aria-labelledby="import-modal-title">
                <header>
                    <h2 id="import-modal-title">{{ __('app.backup.import_title') }}</h2>
                    <button type="button" class="hd-modal-close" data-close aria-label="{{ __('app.buttons.cancel') }}"><i class="fas fa-times"></i></button>
                </header>
                <div class="hd-file">
                    <span class="hd-choice-icon"><i class="fas fa-file-arrow-up"></i></span>
                    <span class="hd-choice-text">
                        <span class="hd-choice-title" data-field="kind"></span>
                        <span class="hd-choice-desc" data-field="name"></span>
                    </span>
                </div>
                <p class="hd-modal-loading" data-field="loading">{{ __('app.backup.reading') }}</p>
                <ul class="hd-counts" data-field="counts" hidden>
                    <li><strong data-field="items">0</strong> {{ __('app.backup.apps') }}</li>
                    <li data-field="icons-row"><strong data-field="icons">0</strong> {{ __('app.backup.icons') }}</li>
                </ul>
                <p class="hd-modal-note" data-field="note" hidden></p>
                <p class="hd-modal-error" data-field="error" hidden></p>
                <footer>
                    <button type="button" class="hd-button" data-close>{{ __('app.buttons.cancel') }}</button>
                    <button type="button" class="hd-button primary" data-confirm disabled>{{ __('app.backup.confirm') }}</button>
                </footer>
            </div>
        </div>
        @else
        <header>
            <div class="section-title">
                {{ __('app.unauthorized_for_form') }}
            </div>
        </header>
        @endif

    </section>


@endsection
