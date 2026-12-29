<?php

/**
 * @package ThemePlate
 */

namespace Tests\Integration;

use PBWebDev\CardanoPress\ISPO\Application;
use PBWebDev\CardanoPress\ISPO\Shortcode;
use Tests\LoadDependencies;
use WP_UnitTestCase;

/**
 * WordPress 6.4 and older pass an empty string for a shortcode without attributes, newer versions an empty
 * array. The WordPress these tests run on never passes the string, so they call the registered callbacks.
 */
class ShortcodeWithoutAttributesTest extends WP_UnitTestCase
{
    use LoadDependencies;

    /** @var array<string, callable> */
    private array $registered;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadDependencies();

        if (! defined('CARDANOPRESS_FILE')) {
            define('CARDANOPRESS_FILE', dirname(__DIR__, 2) . '/cardanopress-ispo.php');
        }

        $this->registered = $GLOBALS['shortcode_tags'];

        new Application(CARDANOPRESS_FILE);
        (new Shortcode())->setupHooks();
    }

    protected function tearDown(): void
    {
        $GLOBALS['shortcode_tags'] = $this->registered;
        parent::tearDown();
    }

    /** @return array<string, array{string, string}> */
    public static function for_shortcode(): array
    {
        return [
            'component' => ['cp-ispo_component', '<div x-data="cardanoPressISPO"%S><p>inner text</p>%w</div>'],
            'template' => ['cp-ispo_template', ''],
            'template_if' => ['cp-ispo_template_if', 'inner text'],
        ];
    }

    /** @dataProvider for_shortcode */
    public function test_an_empty_string_reads_as_an_empty_list(string $tag, string $format): void
    {
        $output = $this->callShortcode($tag, '');

        $this->assertStringMatchesFormat($format, $output);
        $this->assertSame($this->callShortcode($tag, []), $output);
    }

    /** An outside class may override a method with the released signature and read all that WordPress passes. */
    public function test_the_method_gets_the_content_and_the_shortcode_tag(): void
    {
        $tag = 'cp-ispo_component';
        $shortcode = new class extends Shortcode {
            /** @var array<int, mixed> */
            public array $received = [];

            public function doComponent(array $attributes, ?string $content = null): string
            {
                $this->received = func_get_args();

                return '';
            }
        };

        $shortcode->setupHooks();

        $this->callShortcode($tag, '');
        $this->assertSame([[], 'inner text', $tag], $shortcode->received);

        do_shortcode('[' . $tag . ' x="1"]inner text[/' . $tag . ']');
        $this->assertSame([['x' => '1'], 'inner text', $tag], $shortcode->received);
    }

    /** @param array<string, string>|string $attributes */
    private function callShortcode(string $tag, $attributes): string
    {
        return call_user_func($GLOBALS['shortcode_tags'][$tag], $attributes, 'inner text', $tag);
    }
}
