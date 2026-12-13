<?php

/**
 * @package ThemePlate
 */

namespace Tests\Integration;

use PBWebDev\CardanoPress\ISPO\Application;
use PBWebDev\CardanoPress\ISPO\Templates;
use Tests\LoadDependencies;

class TemplatesTest extends \WP_UnitTestCase
{
    use LoadDependencies;

    private string $default;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadDependencies();

        $this->default = get_template_directory() . '/page.php';
        $pageId = self::factory()->post->create(['post_type' => 'page']);

        update_post_meta($pageId, '_wp_page_template', Templates::OVERRIDES_PREFIX . 'page/Dashboard.php');
        $this->go_to((string) get_permalink($pageId));
    }

    private function boot(): Application
    {
        $application = new Application(dirname(__DIR__, 2) . '/cardanopress-ispo.php');

        $application->setupHooks();

        return $application;
    }

    public function test_dashboard_page_keeps_the_theme_template_while_core_is_not_running(): void
    {
        $application = $this->boot();

        $this->assertFalse($application->isReady());
        $this->assertSame($this->default, apply_filters('template_include', $this->default));
    }

    /**
     * Loading the core plugin defines cardanoPress() for good, so the case runs in its own process.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_dashboard_page_loads_the_dashboard_template_while_core_is_running(): void
    {
        $core = dirname(__DIR__, 2) . '/.cache/cardanopress/';

        require_once $core . 'dependencies/vendor/autoload_packages.php';
        require_once $core . 'cardanopress.php';

        $application = $this->boot();

        $this->assertTrue($application->isReady());
        $this->assertSame(
            dirname(__DIR__, 2) . '/templates/page/Dashboard.php',
            apply_filters('template_include', $this->default)
        );
    }
}
