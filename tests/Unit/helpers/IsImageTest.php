<?php

namespace Tests\Unit\helpers;

use Tests\TestCase;

class IsImageTest extends TestCase
{
    public function test_returns_true_when_file_is_image(): void
    {
        $file = file_get_contents(__DIR__ . '/fixtures/heimdall-icon-small.png');

        $actual = isImage($file, 'png');

        $this->assertTrue($actual);
    }

    public function test_returns_false_when_file_extension_is_image_but_content_is_not(): void
    {
        $actual = isImage("<?php ?>", "png");

        $this->assertFalse($actual);
    }

    public function test_returns_false_when_file_extension_is_not_image_but_content_is(): void
    {
        $file = file_get_contents(__DIR__ . '/fixtures/heimdall-icon-small.png');

        $actual = isImage($file, 'php');

        $this->assertFalse($actual);
    }

    public function test_an_svg_is_only_an_image_under_its_own_extension(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"><rect width="1" height="1"/></svg>';

        $this->assertTrue(isImage($svg, 'svg'));
        $this->assertFalse(isImage($svg, 'png'));
        $this->assertFalse(isImage($svg, 'ico'));
    }

    public function test_leaves_no_temporary_files_behind(): void
    {
        $png = file_get_contents(__DIR__ . '/fixtures/heimdall-icon-small.png');
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"><rect width="1" height="1"/></svg>';
        $before = glob('/tmp/image-check-*');

        $this->assertTrue(isImage($png, 'png'));
        $this->assertTrue(isImage($svg, 'svg'));
        $this->assertFalse(isImage('<?php ?>', 'png'));
        $this->assertFalse(isImage('not xml', 'svg'));

        $this->assertSame($before, glob('/tmp/image-check-*'));
    }
}
