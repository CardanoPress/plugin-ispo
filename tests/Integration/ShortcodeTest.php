<?php

/**
 * @package ThemePlate
 */

namespace Tests\Integration;

use PBWebDev\CardanoPress\ISPO\Application;
use PBWebDev\CardanoPress\ISPO\Shortcode;
use Tests\LoadDependencies;

class ShortcodeTest extends \WP_UnitTestCase
{
    use LoadDependencies;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadDependencies();

        if (! defined('CARDANOPRESS_FILE')) {
            define('CARDANOPRESS_FILE', dirname(__DIR__, 2) . '/cardanopress-ispo.php');
        }

        new Application(CARDANOPRESS_FILE);
        (new Shortcode())->setupHooks();
    }

    public function test_template_shortcode_renders_the_named_template(): void
    {
        ob_start();
        Application::getInstance()->template('part/estimate-result');

        $expected = (string) ob_get_clean();

        $this->assertStringContainsString('x-bind:value="getRewards()"', $expected);
        $this->assertSame($expected, do_shortcode('[cp-ispo_template name="part/estimate-result"]'));
    }
}
