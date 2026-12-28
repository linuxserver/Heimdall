<?php

namespace Tests\Unit;

use App\Services\LiveStatsHtml;
use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HtmlSanitizer\Parser\NativeParser;
use Symfony\Component\HtmlSanitizer\Parser\ParserInterface;

class LiveStatsHtmlTest extends TestCase
{
    /** In bytes. The longest view of an app has little more than 1 KB, without its images. */
    private const MAX_MARKUP = 20_000;

    /**
     * What a browser makes of $html, written out as lines: the elements with
     * the attributes that matter for how they look, and the text.
     */
    private function parsed(string $html): array
    {
        $document = HTMLDocument::createFromString(
            '<!DOCTYPE html><body><div>'.$html.'</div></body>',
            LIBXML_NOERROR,
            'UTF-8'
        );

        return $this->lines($document->querySelector('div'));
    }

    private function lines(Node $node, string $indent = ''): array
    {
        $lines = [];
        foreach ($node->childNodes as $child) {
            if ($child instanceof Text && trim($child->textContent) !== '') {
                $lines[] = $indent.preg_replace('/\s+/', ' ', $child->textContent);
            } elseif ($child instanceof Element) {
                $attributes = [];
                foreach ($child->attributes as $attribute) {
                    // Left behind by Font Awesome, and unused by its styles
                    if (! str_starts_with($attribute->name, 'data-') && $attribute->name !== 'xmlns') {
                        $attributes[$attribute->name] = $attribute->value;
                    }
                }
                if (isset($attributes['style'])) {
                    $attributes['style'] = rtrim(preg_replace('/\s*([:;])\s*/', '$1', $attributes['style']), ';');
                }
                ksort($attributes);
                $lines[] = $indent.'<'.$child->localName.'> '.json_encode($attributes, JSON_UNESCAPED_SLASHES);
                array_push($lines, ...$this->lines($child, $indent.'  '));
            }
        }

        return $lines;
    }

    /**
     * The rendered views of the apps that use more than plain text in a list.
     */
    public static function appViews(): array
    {
        $views = [];
        foreach (glob(__DIR__.'/fixtures/livestats/*.html') as $file) {
            $views[basename($file, '.html')] = [file_get_contents($file)];
        }

        return $views;
    }

    #[DataProvider('appViews')]
    public function test_the_view_of_an_app_keeps_its_looks(string $html): void
    {
        // A style block is for the whole page, not only for the tile
        $expected = preg_replace('~<style>.*?</style>~s', '', $html);

        $this->assertNotSame([], $this->parsed($expected));
        $this->assertSame($this->parsed($expected), $this->parsed(LiveStatsHtml::clean($html)));
    }

    public static function otherMarkup(): array
    {
        return [
            'an event handler' => ['<strong onclick="a()">5</strong>', '<strong>5</strong>'],
            'a script' => ['5<script>a()</script>', '5'],
            'a style block' => ['<style>li { color: red }</style>5', '5'],
            'a frame' => ['<iframe src="https://app.test">a</iframe>5', '5'],
            'a link' => ['<a href="https://app.test">5</a>', '5'],
            'a form' => ['<form action="/items"><button>5</button></form>', '5'],
            'an unknown element' => ['Live <at the BBC>, 5', 'Live , 5'],
            'an image from elsewhere' => ['<img src="https://app.test/a.png">', '<img />'],
            'an image from this site' => ['<img src="/a.png">', '<img />'],
            'a document as an image' => ['<img src="data:text/html;base64,AAAA">', '<img />'],
            'an image with other sources' => ['<img srcset="https://app.test/a.png 2x">', '<img />'],
            'an image over several lines' => [
                "<img src=\"\n    data:image/png;base64,AAAA\n    BBBB\n\">",
                '<img src="data:image/png;base64,AAAABBBB" />',
            ],
            'an image with escaped characters' => [
                '<img src="data:image&#47;png;base64,AA&#43;A&#10;AAA&#61;">',
                '<img src="data:image/png;base64,AA&#43;AAAA&#61;" />',
            ],
            'an escaped drawing as an image' => ['<img src="data:image/svg&#43;xml;base64,AAAA">', '<img />'],
            'an escaped quote in an image' => [
                '<img src="data:image/png;base64,AAAA&quot; onerror=&quot;a()">',
                '<img />',
            ],
            'a drawing as an image' => ['<img src="data:image/svg+xml;base64,AAAA">', '<img />'],
            'an icon file as an image' => [
                '<img src="data:image/vnd.microsoft.icon;base64,AAAA">',
                '<img src="data:image/vnd.microsoft.icon;base64,AAAA" />',
            ],
            'other elements of an icon' => [
                '<svg><use href="#a"></use><style>a</style><path d="M0 0" fill="url(#a)"></path></svg>',
                '<svg><path d="M0 0"></path></svg>',
            ],
            'an id' => ['<div id="app">5</div>', '<div>5</div>'],
            'a class of the page' => ['<div class="hd-modal title">5</div>', '<div class="title">5</div>'],
            'only classes of the page' => ['<div class="quicklauncher">5</div>', '<div>5</div>'],
            'escaped text' => ['&lt;b&gt; &amp; 5', '&lt;b&gt; &amp; 5'],
            'text with a smaller-than sign' => ['1 < 2', '1 &lt; 2'],
            'invalid text' => ["\xff5", ''],
            'nothing' => ['', ''],
        ];
    }

    #[DataProvider('otherMarkup')]
    public function test_only_harmless_markup_is_kept(string $html, string $expected): void
    {
        $this->assertSame($expected, LiveStatsHtml::clean($html));
    }

    public static function styles(): array
    {
        return [
            'one declaration' => ['color: red', 'color: red'],
            'no spaces, upper case and a closing semicolon' => ['COLOR:#FFF;', 'COLOR: #FFF'],
            'several values' => ['margin: 0 2px -1.5em auto', 'margin: 0 2px -1.5em auto'],
            'a colour with an opacity' => [
                'border-left: 1px solid rgb(255 255 255 / 15%)',
                'border-left: 1px solid rgb(255 255 255 / 15%)',
            ],
            'important' => ['width: 50% !important', 'width: 50% !important'],
            'a position' => ['position: fixed; top: 0; color: red', 'color: red'],
            'a layer' => ['z-index: 9; color: red', 'color: red'],
            'a variable' => ['--a: red; color: var(--a)', null],
            'an address' => ['background: url(https://app.test/a.png)', null],
            'an address after a colour' => ['background: rgb(1,2,3) url(//app.test)', null],
            'an address inside a colour' => ['background: rgb(url(//app.test))', null],
            'an escaped address' => ['background: u\72l(//app.test)', null],
            'an escaped property' => ['po\73ition: fixed', null],
            'a comment' => ['color: red/**/', null],
            'a quoted semicolon' => ['color: "a;color:red;b"', 'color: red'],
            'no value' => ['color', null],
            'nothing' => ['', null],
        ];
    }

    #[DataProvider('styles')]
    public function test_only_styles_that_stay_inside_the_tile_are_kept(string $style, ?string $expected): void
    {
        $this->assertSame(
            $expected === null ? '<li>5</li>' : '<li style="'.$expected.'">5</li>',
            LiveStatsHtml::clean('<li style="'.htmlspecialchars($style).'">5</li>')
        );
    }

    public function test_a_very_long_text_is_cut_off(): void
    {
        $clean = LiveStatsHtml::clean(str_repeat('é ', 500_000).'<script>a()</script>');

        $this->assertNotSame('', $clean);
        $this->assertLessThanOrEqual(self::MAX_MARKUP, strlen($clean));
    }

    /** A parser that keeps what it is given in $parsed. Too much of it could take minutes to parse. */
    private function recordingParser(): ParserInterface
    {
        return new class(self::MAX_MARKUP) implements ParserInterface
        {
            public array $parsed = [];

            public function __construct(private int $max)
            {
            }

            public function parse(string $html, string $context = 'body'): ?Node
            {
                $this->parsed[] = $html;

                return strlen($html) > $this->max ? null : (new NativeParser)->parse($html, $context);
            }
        };
    }

    /** Each of them longer than all that is read */
    public static function longMarkup(): array
    {
        $image = 'data:image/png;base64,';
        $attributes = implode('/', range(1, 200_000));

        return [
            'text' => [str_repeat('a ', 600_000)],
            'elements' => [str_repeat('<b>5</b>', 150_000)],
            'elements inside each other' => [str_repeat('<div>', 240_000)],
            'attributes' => ['<b '.str_replace('/', ' ', $attributes).'>5</b>'],
            'attributes with a slash between them' => ['<b '.$attributes.'>5</b>'],
            'attributes after the start of an image' => ['<b ;base64,'.$attributes.'>5</b>'],
            'attributes after an image' => ['<img src="'.$image.'AAAA"'.$attributes.'>'],
            'attributes after an open image' => ['<img src="'.$image.$attributes.'>'],
            'attributes after an image without quotes' => ['<img src='.$image.' '.$attributes.'>'],
            'attributes after an image with two kinds of quotes' => ['<img src="'.$image.$attributes."'>"],
            'another attribute that looks like an image' => ['<b title="'.$image.$attributes.'">5</b>'],
            'a class' => ['<b class="'.str_repeat('title ', 200_000).'">5</b>'],
            'a style' => ['<b style="'.str_repeat('color:red;', 120_000).'">5</b>'],
            'entities' => [str_repeat('&amp;', 240_000)],
            'many small images' => [str_repeat('<img src="'.$image.'AAAA">', 40_000)],
        ];
    }

    #[DataProvider('longMarkup')]
    public function test_only_a_limited_length_is_parsed(string $html): void
    {
        $parser = $this->recordingParser();

        LiveStatsHtml::clean($html, $parser);

        // The time that takes can grow with the square of the length
        $this->assertCount(1, $parser->parsed);
        $this->assertLessThanOrEqual(self::MAX_MARKUP, strlen($parser->parsed[0]));
    }

    #[TestWith(['src="data:'], 'with a quote')]
    #[TestWith(['src=data:'], 'without quotes')]
    #[TestWith(['src=data:=='], 'without quotes and with padding')]
    public function test_the_starts_of_many_images_are_each_read_once(string $start): void
    {
        $html = str_repeat($start, intdiv(1_000_000, strlen($start)));
        $time = microtime(true);

        LiveStatsHtml::clean($html);

        // It takes some milliseconds, and many seconds if each is read up to the end
        $this->assertLessThan(2, microtime(true) - $time);
    }

    /** In a process of its own, as PCRE keeps what it has compiled */
    #[RunInSeparateProcess]
    public function test_the_length_is_limited_when_the_images_cannot_be_found(): void
    {
        ini_set('pcre.jit', '0');
        $html = '<img src="data:image/png;base64,'.str_repeat('AAAA', 100_000).'"><b onclick="a()">5</b>';
        $failed = 0;

        // How much the pattern needs depends on the version of PCRE
        foreach (range(1, 10) as $limit) {
            ini_set('pcre.backtrack_limit', (string) $limit);
            $parser = $this->recordingParser();

            $this->assertStringNotContainsString('onclick', LiveStatsHtml::clean($html, $parser));

            foreach ($parser->parsed as $parsed) {
                $this->assertLessThanOrEqual(self::MAX_MARKUP, strlen($parsed));
                $failed += str_contains($parsed, 'data:') ? 1 : 0;
            }
        }
        $this->assertGreaterThan(0, $failed, 'The images were always found');
    }

    public function test_images_do_not_count_as_markup(): void
    {
        $html = '<img src="data:image/png;base64,'.str_repeat('AAAA', 100_000).'" /><b>5</b>'
            .str_repeat('<img src="data:image/gif;base64,'.str_repeat('BBBB', 200).'" />', 100).'<b>6</b>';

        $this->assertSame($html, LiveStatsHtml::clean($html));
    }

    #[TestWith(['src=%s'], 'without quotes')]
    #[TestWith(["src = '%s'"], 'with spaces and single quotes')]
    #[TestWith(["SRC=\n\"%s\""], 'in upper case and on the next line')]
    public function test_an_image_does_not_count_as_markup_however_it_is_written(string $attribute): void
    {
        $image = 'data:image/png;base64,'.str_repeat('AAAA', 100_000);

        $this->assertSame(
            '<img src="'.$image.'" title="a" /><b>5</b>',
            LiveStatsHtml::clean('<img '.sprintf($attribute, $image).' title="a"><b>5</b>')
        );
    }

    public function test_an_image_that_is_not_kept_does_not_count_as_markup(): void
    {
        $image = '<img src="data:image/svg+xml;base64,'.str_repeat('AAAA', 100_000).'">';

        $this->assertSame('<img /><b>5</b>', LiveStatsHtml::clean($image.'<b>5</b>'));
    }

    public function test_a_very_large_image_is_left_out(): void
    {
        $image = '<img src="data:image/png;base64,'.str_repeat('AAAA', 300_000).'" />';

        $this->assertSame('<b>5</b>', LiveStatsHtml::clean('<b>5</b>'.$image));
    }

    public function test_a_very_long_answer_is_not_cut_off_inside_a_character(): void
    {
        $image = '<img src="data:image/png;base64,'.str_repeat('AAAA', 249_980).'" />';
        $text = str_repeat('é', 100);
        // One of the two ends in the middle of an "é"
        foreach (['5', '55'] as $start) {
            $clean = LiveStatsHtml::clean($start.$image.$text);

            $this->assertStringStartsWith($start.$image.'é', $clean);
            $this->assertStringEndsWith('é', $clean);
            $this->assertLessThan(strlen($start.$image.$text), strlen($clean));
        }
    }

    public function test_an_image_is_put_back_only_where_an_image_can_be(): void
    {
        $image = 'src="data:image/png;base64,AAAA"';

        foreach (['<b '.$image.'>5</b>', '<!-- '.$image.' -->5', "<b title='".$image."'>5</b>", $image] as $html) {
            $this->assertStringNotContainsString('AAAA', LiveStatsHtml::clean($html));
        }
    }

    public function test_the_name_in_the_place_of_an_image_cannot_be_known(): void
    {
        $parser = $this->recordingParser();
        $html = '<img src="data:image/png;base64,AAAA">';

        LiveStatsHtml::clean($html, $parser);
        $clean = LiveStatsHtml::clean($html.$parser->parsed[0], $parser);

        $this->assertStringNotContainsString('AAAA', implode($parser->parsed));
        $this->assertSame('<img src="data:image/png;base64,AAAA" /><img />', $clean);
    }
}
