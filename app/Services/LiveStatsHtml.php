<?php

namespace App\Services;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerAction;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Parser\ParserInterface;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Cleans the live stats HTML of a tile. It holds values from the service
 * behind the app, and most apps print those without escaping them, so only
 * the markup that app views need is kept.
 *
 * The attributes below are all there are: links, forms, scripts, event
 * handlers and addresses of any other file are left out. The text of other
 * elements stays, except for the ones whose text is not meant to be read.
 */
class LiveStatsHtml implements AttributeSanitizerInterface
{
    private const TEXT_ELEMENTS = [
        'ul', 'ol', 'li', 'div', 'p', 'span', 'strong', 'b', 'em', 'i', 'small', 'sub', 'sup', 'br',
    ];

    /** With the attributes each of them keeps */
    private const IMAGE_ELEMENTS = [
        'img' => ['class', 'style', 'title', 'src', 'alt', 'width', 'height'],
        'svg' => ['class', 'viewbox', 'width', 'height', 'fill', 'role', 'aria-hidden'],
        'path' => ['d', 'fill'],
    ];

    private const DROPPED_ELEMENTS = [
        'script', 'style', 'title', 'template', 'textarea', 'select', 'iframe', 'object',
        'noscript', 'noembed', 'noframes', 'xmp',
    ];

    /**
     * The classes Heimdall has live stats styles for. Any other could put on
     * the styles of a dialog, which cover the page, or be found by a script.
     */
    private const CLASSES = ['livestats', 'flexcolumn', 'title', 'right', 'title-marquee', 'no-marquee'];

    /** Font Awesome icons */
    private const ICON_CLASS = '/^(fa[a-z]?|fa-[a-z0-9-]+|svg-inline--fa)$/D';

    /** Nothing that takes a tile's content out of the tile, such as position */
    private const STYLE_PROPERTY = '/^(
        color | background(-color)? | opacity |
        (margin|padding)(-(top|right|bottom|left))? |
        border(-(top|right|bottom|left))?(-(width|style|color))? | border-radius |
        ((min|max)-)?(width|height) |
        font-(size|weight|style) | line-height | letter-spacing |
        text-(align|decoration|transform|overflow) | white-space | vertical-align | overflow |
        display | flex(-(direction|wrap|grow|shrink|basis))? | gap | justify-content | align-(items|self)
    )$/xiD';

    /** Words, numbers and colours. A colour is the only function, so there is no url(). */
    private const STYLE_VALUE = '/^([a-z0-9#%.,+\s-]|\b(rgb|hsl)a?\([a-z0-9%.,\/\s-]*\))+(!\s*important)?$/iD';

    private const ATTRIBUTE_VALUES = [
        // Images made of pixels only, so no SVG
        'src' => '~^data:image/(png|gif|jpe?g|webp|avif|bmp|x-icon|vnd\.microsoft\.icon);base64,[a-z0-9+/=]+$~iD',
        'fill' => '/^(#[0-9a-f]+|[a-z]+)$/iD',
    ];

    /**
     * In bytes, with the images taken out. Far more than fits in a tile. The
     * time that reading takes can grow with the square of this.
     */
    private const MAX_MARKUP = 20_000;

    /** In bytes, with the images */
    private const MAX_LENGTH = 1_000_000;

    /**
     * An image inside the HTML: the whole value of a src attribute, with or
     * without quotes around it. Every repetition is possessive and stops where
     * the next image could start, at a quote or else a "=", so that a long text
     * is read only once. It starts at the "=", as without its compiler PCRE
     * looks for both cases of a letter up to the end each time.
     */
    private const IMAGE = '~(?<=\bsrc|\bsrc\s)=\s*+
        (?:(["\'])\K\s*+data:[^"\'<>]*+(?=\1)|\Kdata:[^\s"\'<>=]*+=*+(?=[\s>]))~xi';

    /** @param array<string, string> $images Those taken out, by what is in their place */
    private function __construct(private array $images)
    {
    }

    /**
     * The parser never gets more than MAX_MARKUP, whatever the HTML looks like.
     * Images take most of the room, so those are replaced by a short name
     * before that and put back when the src of an img is cleaned. The names are
     * random, so the HTML cannot hold one of its own.
     *
     * @param ParserInterface|null $parser For tests, to see what is parsed
     */
    public static function clean(string $html, ?ParserInterface $parser = null): string
    {
        // Not in the middle of a character, as invalid text is left out as a whole
        $html = mb_strcut($html, 0, self::MAX_LENGTH, 'UTF-8');

        $images = [];
        $prefix = bin2hex(random_bytes(16)).'-';
        $markup = preg_replace_callback(self::IMAGE, function (array $match) use (&$images, $prefix): string {
            $name = $prefix.count($images);
            $images[$name] = $match[0];

            return $name;
        }, $html);

        // Without the images taken out, the same limit applies to all of it
        return (new HtmlSanitizer(self::config($images), $parser))->sanitize($markup ?? $html);
    }

    private static function config(array $images): HtmlSanitizerConfig
    {
        $config = (new HtmlSanitizerConfig)
            ->defaultAction(HtmlSanitizerAction::Block)
            ->allowMediaSchemes(['data'])
            ->withAttributeSanitizer(new self($images))
            ->withMaxInputLength(self::MAX_MARKUP);

        foreach (self::TEXT_ELEMENTS as $element) {
            $config = $config->allowElement($element, ['class', 'style', 'title']);
        }
        foreach (self::IMAGE_ELEMENTS as $element => $attributes) {
            $config = $config->allowElement($element, $attributes);
        }
        foreach (self::DROPPED_ELEMENTS as $element) {
            $config = $config->dropElement($element);
        }

        return $config;
    }

    /**
     * All that are allowed. By name, as that puts this class before the
     * package's own check of addresses, which refuses one with line breaks.
     */
    public function getSupportedElements(): ?array
    {
        return [...self::TEXT_ELEMENTS, ...array_keys(self::IMAGE_ELEMENTS)];
    }

    public function getSupportedAttributes(): ?array
    {
        return ['class', 'style', ...array_keys(self::ATTRIBUTE_VALUES)];
    }

    /** Returns null to leave the attribute out */
    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        return match ($attribute) {
            'class' => $this->classes($value),
            'style' => $this->style($value),
            'src' => $this->plainValue($attribute, $this->image($value) ?? $value),
            default => $this->plainValue($attribute, $value),
        };
    }

    /** The image that was taken out for this name, as the parser would have read it */
    private function image(string $name): ?string
    {
        return isset($this->images[$name])
            ? html_entity_decode($this->images[$name], ENT_QUOTES | ENT_HTML5, 'UTF-8')
            : null;
    }

    private function plainValue(string $attribute, string $value): ?string
    {
        // An image can be spread over several lines
        $value = preg_replace('/\s+/', '', $value);

        return preg_match(self::ATTRIBUTE_VALUES[$attribute], $value) ? $value : null;
    }

    private function classes(string $value): ?string
    {
        $classes = array_filter(
            preg_split('/\s+/', $value),
            fn (string $class) => in_array($class, self::CLASSES, true) || preg_match(self::ICON_CLASS, $class)
        );

        return implode(' ', $classes) ?: null;
    }

    private function style(string $value): ?string
    {
        $declarations = [];
        foreach (explode(';', $value) as $declaration) {
            [$property, $setting] = array_map('trim', explode(':', $declaration, 2) + ['', '']);
            if (preg_match(self::STYLE_PROPERTY, $property) && preg_match(self::STYLE_VALUE, $setting)) {
                $declarations[] = $property.': '.$setting;
            }
        }

        return implode('; ', $declarations) ?: null;
    }
}
