<?php

namespace Tests\Unit\helpers;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SanitizeSvgTest extends TestCase
{
    private const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private static function svg(string $content): string
    {
        return '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 9 9">'
            .$content.'</svg>';
    }

    public static function remoteReferences(): array
    {
        return [
            'image' => ['<image href="https://example.com/a.png"/>'],
            'image without a scheme' => ['<image xlink:href="//example.com/a.png"/>'],
            'link' => ['<a href="https://example.com/"><rect width="1" height="1"/></a>'],
            'fill' => ['<rect width="1" height="1" fill="url(https://example.com/a.svg#b)"/>'],
            'style attribute' => ['<rect width="1" height="1" style="fill:url(https://example.com/a.svg#b)"/>'],
            'style import' => ['<style>@import url(https://example.com/a.css);</style>'],
            'style background' => ['<style>rect{background:url("https://example.com/a.png")}</style>'],
        ];
    }

    #[DataProvider('remoteReferences')]
    public function test_references_to_other_sites_are_removed(string $content): void
    {
        $clean = sanitizeSvg(self::svg($content.'<circle r="4"/>'));

        $this->assertStringNotContainsString('example.com', $clean);
        $this->assertStringContainsString('<circle r="4"', $clean);
    }

    public function test_scripts_are_removed(): void
    {
        $clean = sanitizeSvg(self::svg('<script>alert(1)</script><circle r="4" onload="alert(2)"/>'));

        $this->assertStringNotContainsString('alert', $clean);
        $this->assertStringContainsString('<circle r="4"', $clean);
    }

    /**
     * What app icons are made of: gradients, clip paths, reused shapes, style
     * blocks and embedded images.
     */
    public function test_an_ordinary_icon_is_left_as_it_is(): void
    {
        $icon = self::svg(
            '<defs><linearGradient id="g"><stop offset="0" stop-color="#e5a00d"/><stop offset="1"/></linearGradient>'
            .'<clipPath id="c"><rect width="9" height="9"/></clipPath><path id="p" d="M0 0h9v9z"/></defs>'
            .'<style>.a{fill:url(#g);stroke:#fff}</style>'
            .'<g clip-path="url(#c)"><use xlink:href="#p" class="a"/><use href="#p" style="fill:url(#g)"/>'
            .'<circle cx="5" cy="5" r="4" fill="url(\'#g\')" transform="rotate(45)"/>'
            .'<image width="1" height="1" xlink:href="'.self::PNG.'"/></g>'
        );

        $this->assertXmlStringEqualsXmlString($icon, sanitizeSvg($icon));
    }

    public function test_an_svg_that_is_not_well_formed_is_refused(): void
    {
        $this->assertNull(sanitizeSvg(self::svg('<circle r="1">&nbsp;')));
        $this->assertNull(sanitizeSvg('not xml'));
        $this->assertNull(sanitizeSvg(''));
    }
}
