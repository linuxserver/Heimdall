<?php
$treat_tags_as = \App\Setting::fetch('treat_tags_as');
?>
{{-- The web server's login can change the user, and this setting with it, after the dash has read its items. --}}
@if( $treat_tags_as == 'tags' && isset($taglist))
    @php($taglist = $taglist->filter->isShownToVisitor())
    @if($taglist->first())
        {{-- The stored tag can have been unpinned since, and only a listed one can be selected. --}}
        @php($default_tag = \App\Setting::fetch('default_tag'))
        <div id="taglist" class="taglist" data-default-tag="{{ $taglist->containsStrict('tag_url', $default_tag) ? $default_tag : '' }}">
            <div class="tag white current" data-tag="all">All</div>
            @foreach($taglist as $tag)
                <div class="tag link{{ title_color($tag->colour) }}" style="background-color: {{ $tag->colour }}" data-tag="tag-{{ $tag->tag_url }}">{{ $tag->title }}</div>
            @endforeach
        </div>
    @endif
@endif
