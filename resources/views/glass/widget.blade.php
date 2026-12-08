{{-- One grid cell. gs-* attributes are read by gridstack; data-* by glass.js when saving. --}}
<div class="grid-stack-item w-{{ $widget->type }}"
     @if(array_key_exists('x', $widget->getAttributes())) gs-x="{{ $widget->x }}" gs-y="{{ $widget->y }}" @endif
     gs-w="{{ $widget->w }}" gs-h="{{ $widget->h }}"
     gs-min-w="{{ $widget->minW() }}" gs-min-h="{{ $widget->minH() }}"
     @if($widget->type === 'apps') gs-size-to-content="true" @endif
     data-type="{{ $widget->type }}"
     @if($widget->type === 'apps') data-tag="{{ $widget->tag() }}" @endif>
    <section class="grid-stack-item-content glass glass-widget">
        {{-- The widget's own markup comes first: gridstack sizes "fit to content" widgets by the first child. --}}
        @include('glass.widgets.'.$widget->type, ['widget' => $widget])
        <div class="widget-tools">
            <button type="button" class="widget-handle" aria-label="Move this widget">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="9" cy="6" r="1.6"/><circle cx="15" cy="6" r="1.6"/><circle cx="9" cy="12" r="1.6"/><circle cx="15" cy="12" r="1.6"/><circle cx="9" cy="18" r="1.6"/><circle cx="15" cy="18" r="1.6"/></svg>
            </button>
            <button type="button" class="widget-remove" aria-label="Remove this widget">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
            </button>
        </div>
    </section>
</div>
