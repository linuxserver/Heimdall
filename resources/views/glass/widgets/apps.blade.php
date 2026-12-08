<?php
    $tag = $widget->tag();
    $tag_model = $tag === 'all' ? null : $tags->firstWhere('id', (int) $tag);
    $shown = $tag_model
        ? $apps->filter(fn ($app) => $app->parents->contains('id', $tag_model->id))
        : $apps;
    $uid = 'w'.substr(md5($tag.'-'.($widget->id ?? spl_object_id($widget))), 0, 8);
?>
<div class="apps">
    <div class="apps-head">
        <h2 class="widget-title" id="{{ $uid }}-title">{{ $tag_model ? $tag_model->title : 'Apps' }}</h2>
        @if(! $tag_model && $tags->isNotEmpty())
        <div class="apps-tabs" role="toolbar" aria-label="Filter apps by tag">
            <button type="button" class="apps-tab" aria-pressed="true" data-filter="all">All</button>
            @foreach($tags as $t)
            <button type="button" class="apps-tab" aria-pressed="false" data-filter="{{ $t->id }}">{{ $t->title }}</button>
            @endforeach
        </div>
        @endif
    </div>
    @if($tag === 'all' || $tag_model)
    <ul class="tiles" aria-labelledby="{{ $uid }}-title">
        @foreach($shown as $app)
        <li class="tile-cell" data-tags=" {{ $app->parents->pluck('id')->reject(fn ($id) => (int) $id === 0)->implode(' ') }} " data-title="{{ mb_strtolower($app->title) }}">
            <a class="tile" href="{{ $app->link }}"{!! $app->link_target !!} rel="noopener noreferrer">
                <span class="tile-icon" @if($app->colour) style="--tile-colour: {{ $app->colour }}" @endif>
                    @if($app->icon)
                    <img src="{{ $app->icon_url }}" alt="" loading="lazy">
                    @else
                    <span aria-hidden="true">{{ mb_strtoupper(mb_substr($app->title, 0, 1)) }}</span>
                    @endif
                </span>
                <span class="tile-name">{{ $app->title }}</span>
            </a>
        </li>
        @endforeach
    </ul>
    @else
    <p class="apps-missing">This tag is gone or hidden. Remove this widget in Edit layout.</p>
    @endif
</div>
