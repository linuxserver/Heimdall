<?php
$treat_tags_as = \App\Setting::fetch('treat_tags_as');
$default_tag = \App\Setting::fetch('default_tag');
?>
@if( $treat_tags_as == 'tags')
    @if($taglist->first())
        <div id="taglist" class="taglist" data-default-tag="{{ $taglist->contains('tag_url', $default_tag) ? $default_tag : '' }}">
            <div class="tag white current" data-tag="all">All</div>
            @foreach($taglist as $tag)
                <div class="tag link{{ title_color($tag->colour) }}" style="background-color: {{ $tag->colour }}" data-tag="tag-{{ $tag->tag_url }}">{{ $tag->title }}</div>
            @endforeach
        </div>
    @endif
@endif
