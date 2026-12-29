<?php

/**
 * @package ThemePlate
 */

namespace Tests\Integration;

use PBWebDev\CardanoPress\ISPO\Admin;
use PBWebDev\CardanoPress\ISPO\Application;
use PBWebDev\CardanoPress\ISPO\Manifest;
use PBWebDev\CardanoPress\ISPO\Templates;
use Tests\LoadDependencies;

/**
 * Loading the core plugin defines cardanoPress() for good, and delegationPool() keeps its data in a static,
 * so each case runs in its own process.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class ShowcasePoolTest extends \WP_UnitTestCase
{
    use LoadDependencies;

    private const FIRST = ['pool_id' => 'pool1first', 'network' => 'mainnet', 'ration' => '11'];
    private const SECOND = ['pool_id' => 'pool1second', 'network' => 'mainnet', 'ration' => '22'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadDependencies();
    }

    /**
     * @param array<int, array<string, string>> $rows the saved pools
     * @param string[] $cached the pools whose details are held, in order
     */
    private function boot(array $rows, array $cached): Application
    {
        $details = [];

        foreach ($cached as $poolId) {
            $details[$poolId] = ['pool_id' => $poolId, 'name' => 'Name of ' . $poolId];
        }

        update_option(Admin::OPTION_KEY, ['settings' => $rows]);
        update_option('cp-ispo-pool-data', $details);
        update_option('tcs_cp-ispo-pool-data', time() + HOUR_IN_SECONDS, false);

        $core = dirname(__DIR__, 2) . '/.cache/cardanopress/';

        require_once $core . 'dependencies/vendor/autoload_packages.php';
        require_once $core . 'cardanopress.php';

        return new Application(dirname(__DIR__, 2) . '/cardanopress-ispo.php');
    }

    private function visitPage(?string $showcase): void
    {
        $page = self::factory()->post->create(['post_type' => 'page']);

        if (null !== $showcase) {
            update_post_meta($page, Admin::OPTION_KEY . '_pool_id', $showcase);
        }

        $GLOBALS['post'] = get_post($page);
    }

    /** @return array<string, array{0: string|null, 1: string[], 2: string}> */
    public function providePagesWithTheirPool(): array
    {
        $held = ['pool1gone', 'pool1first', 'pool1second'];
        $refreshed = ['pool1first', 'pool1second'];

        return [
            'saved Showcase Pool' => ['pool1second', $held, 'pool1second'],
            'saved Showcase Pool, no details held' => ['pool1second', [], 'pool1second'],
            'no Showcase Pool' => [null, $refreshed, 'pool1first'],
            'no Showcase Pool, no details held' => [null, [], 'pool1first'],
            'no Showcase Pool, details of a removed pool held first' => [null, $held, 'pool1gone'],
            'removed Showcase Pool, its details still held' => ['pool1gone', $held, 'pool1gone'],
            'removed Showcase Pool, its details gone' => ['pool1gone', $refreshed, ''],
        ];
    }

    /**
     * @dataProvider providePagesWithTheirPool
     * @param string[] $cached
     */
    public function test_the_root_element_names_the_pool_that_the_page_shows(
        ?string $showcase,
        array $cached,
        string $poolId
    ): void {
        $this->visitPage($showcase);

        $application = $this->boot([self::FIRST, self::SECOND], $cached);

        $this->assertSame($poolId, $application->delegationPool()['pool_id']);
        $this->assertStringContainsString(
            ' data-pool="' . ($poolId ?: 'none') . '" ',
            $application->component(false)->cardanoPressISPO()
        );
    }

    public function test_each_root_element_names_the_pool_of_its_own_post(): void
    {
        $application = $this->boot([self::FIRST, self::SECOND], ['pool1first', 'pool1second']);
        $named = [];

        foreach (['pool1second', 'pool1first'] as $showcase) {
            $this->visitPage($showcase);
            preg_match('/data-pool="([^"]*)"/', $application->component(false)->cardanoPressISPO(), $matches);

            $named[] = $matches[1] ?? null;
        }

        $this->assertSame(['pool1second', 'pool1first'], $named);
    }

    /** @return string|false */
    private function poolHandedToTheScript(string $template)
    {
        $page = self::factory()->post->create(['post_type' => 'page']);

        update_post_meta($page, '_wp_page_template', $template);
        update_post_meta($page, Admin::OPTION_KEY . '_pool_id', 'pool1second');
        $this->go_to((string) get_permalink($page));

        $manifest = new Manifest(dirname(__DIR__, 2) . '/assets/dist', '1');

        $manifest->enqueueAssets();
        $manifest->autoEnqueues();

        return wp_scripts()->get_data(Manifest::HANDLE_PREFIX . 'script', 'data');
    }

    public function test_a_page_on_the_dashboard_template_hands_its_pool_to_the_script(): void
    {
        $this->boot([self::FIRST, self::SECOND], ['pool1first', 'pool1second']);

        $this->assertSame(
            'var cardanoPressISPOPool = {"id":"pool1second"};',
            $this->poolHandedToTheScript(Templates::OVERRIDES_PREFIX . 'page/Dashboard.php')
        );
    }

    public function test_a_page_on_another_template_hands_no_pool_to_the_script(): void
    {
        $this->boot([self::FIRST, self::SECOND], ['pool1first', 'pool1second']);

        $this->assertFalse($this->poolHandedToTheScript('default'));
    }
}
