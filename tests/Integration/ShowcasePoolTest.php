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
    private const WITHOUT_ID = ['network' => 'mainnet', 'ration' => '44'];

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

    private function assertPageShows(string $poolId, string $name, Application $application): void
    {
        $pool = $application->delegationPool();

        $this->assertSame([$poolId, $name], [$pool['pool_id'], $pool['name']]);
    }

    private function assertPageReadsSettings(string $poolId, string $ration, Application $application): void
    {
        $this->assertSame(
            [$poolId, $ration],
            [$application->option('delegation_pool_id'), $application->option('rewards_ration')]
        );
    }

    /** @return array<string, array{0: string|null, 1: string}> */
    public function providePagesWithTheirPool(): array
    {
        return [
            'saved Showcase Pool' => ['pool1second', 'pool1second'],
            'no Showcase Pool' => [null, 'pool1first'],
            'removed Showcase Pool' => ['pool1gone', 'pool1first'],
        ];
    }

    /** @dataProvider providePagesWithTheirPool */
    public function test_the_root_element_names_the_pool_of_the_page(?string $showcase, string $poolId): void
    {
        $this->visitPage($showcase);

        $application = $this->boot([self::FIRST, self::SECOND], ['pool1gone', 'pool1first', 'pool1second']);

        $this->assertStringContainsString(
            ' data-pool="' . $poolId . '" ',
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

    /** @return array<string, array{0: string[], 1: string}> */
    public function provideDetailsForASavedShowcasePool(): array
    {
        return [
            'details held' => [['pool1first', 'pool1second'], 'Name of pool1second'],
            'details held behind a removed pool' => [['pool1gone', 'pool1first', 'pool1second'], 'Name of pool1second'],
            'details not held' => [['pool1first'], ''],
        ];
    }

    /**
     * @dataProvider provideDetailsForASavedShowcasePool
     * @param string[] $cached
     */
    public function test_a_page_shows_its_saved_showcase_pool(array $cached, string $name): void
    {
        $this->visitPage('pool1second');

        $application = $this->boot([self::FIRST, self::SECOND], $cached);

        $this->assertPageShows('pool1second', $name, $application);
        $this->assertPageReadsSettings('pool1second', '22', $application);
    }

    /** @return array<string, array{0: string[], 1: string}> */
    public function provideDetailsAfterARemoval(): array
    {
        return [
            'details of the removed pool still held' => [
                ['pool1gone', 'pool1first', 'pool1second'],
                'Name of pool1first',
            ],
            'details of the removed pool gone' => [['pool1first', 'pool1second'], 'Name of pool1first'],
            'details of the removed pool only' => [['pool1gone'], ''],
        ];
    }

    /**
     * @dataProvider provideDetailsAfterARemoval
     * @param string[] $cached
     */
    public function test_a_page_with_a_removed_showcase_pool_shows_the_first_saved_pool(
        array $cached,
        string $name
    ): void {
        $this->visitPage('pool1gone');

        $application = $this->boot([self::FIRST, self::SECOND], $cached);

        $this->assertPageShows('pool1first', $name, $application);
        $this->assertPageReadsSettings('pool1first', '11', $application);
    }

    /**
     * @dataProvider provideDetailsAfterARemoval
     * @param string[] $cached
     */
    public function test_a_page_with_a_removed_showcase_pool_skips_a_first_row_without_a_pool_id(
        array $cached,
        string $name
    ): void {
        $this->visitPage('pool1gone');

        $application = $this->boot([self::WITHOUT_ID, self::FIRST, self::SECOND], $cached);

        $this->assertPageShows('pool1first', $name, $application);
        $this->assertPageReadsSettings('pool1first', '11', $application);
    }

    /** @return array<string, array{0: string, 1: string[], 2: bool}> */
    public function provideDelegators(): array
    {
        $held = ['pool1gone', 'pool1first', 'pool1second'];
        $refreshed = ['pool1first', 'pool1second'];

        return [
            'to the first saved pool, details of the removed pool still held' => ['pool1first', $held, true],
            'to the first saved pool, details of the removed pool gone' => ['pool1first', $refreshed, true],
            'to the removed pool, its details still held' => ['pool1gone', $held, false],
            'to the removed pool, its details gone' => ['pool1gone', $refreshed, false],
        ];
    }

    /**
     * @dataProvider provideDelegators
     * @param string[] $cached
     */
    public function test_a_page_with_a_removed_showcase_pool_knows_the_first_saved_pools_delegators(
        string $delegatedTo,
        array $cached,
        bool $delegated
    ): void {
        $user = self::factory()->user->create();
        update_user_meta($user, 'cardanopress_account_info', ['active' => true, 'pool_id' => $delegatedTo]);
        wp_set_current_user($user);
        $this->visitPage('pool1gone');

        $application = $this->boot([self::FIRST, self::SECOND], $cached);

        $this->assertSame($delegatedTo, cardanoPress()->userProfile()->getAccountInfo()['pool_id']);
        $this->assertSame($delegated, $application->isUserDelegated());
    }

    /**
     * @dataProvider provideDetailsAfterARemoval
     * @param string[] $cached
     */
    public function test_a_page_without_a_showcase_pool_shows_the_first_saved_pool(array $cached, string $name): void
    {
        $this->visitPage(null);

        $application = $this->boot([self::FIRST, self::SECOND], $cached);

        $this->assertPageShows('pool1first', $name, $application);
        $this->assertPageReadsSettings('pool1first', '11', $application);
    }

    /** @return array<string, array{0: string|null, 1: string[], 2: string, 3: string}> */
    public function providePagesWithoutASavedPool(): array
    {
        return [
            'removed Showcase Pool, details held' => [
                'pool1gone',
                ['pool1first', 'pool1gone'],
                'pool1gone',
                'Name of pool1gone',
            ],
            'removed Showcase Pool, details not held' => ['pool1gone', [], '', ''],
            'no Showcase Pool, details held' => [
                null,
                ['pool1first', 'pool1gone'],
                'pool1first',
                'Name of pool1first',
            ],
            'no Showcase Pool, details not held' => [null, [], '', ''],
        ];
    }

    /**
     * @dataProvider providePagesWithoutASavedPool
     * @param string[] $cached
     */
    public function test_a_page_shows_only_held_details_once_no_pool_is_saved(
        ?string $showcase,
        array $cached,
        string $poolId,
        string $name
    ): void {
        $this->visitPage($showcase);

        $application = $this->boot([], $cached);

        $this->assertPageShows($poolId, $name, $application);
        $this->assertPageReadsSettings('', '', $application);
    }

    /**
     * @dataProvider providePagesWithoutASavedPool
     * @param string[] $cached
     */
    public function test_a_page_shows_only_held_details_while_the_only_row_has_no_pool_id(
        ?string $showcase,
        array $cached,
        string $poolId,
        string $name
    ): void {
        $this->visitPage($showcase);

        $application = $this->boot([self::WITHOUT_ID], $cached);

        $this->assertPageShows($poolId, $name, $application);
        $this->assertPageReadsSettings('', '44', $application);
    }

    public function test_a_page_without_a_showcase_pool_reads_the_first_row_even_without_a_pool_id(): void
    {
        $this->visitPage(null);

        $application = $this->boot([self::WITHOUT_ID, self::FIRST], ['pool1first']);

        $this->assertPageShows('pool1first', 'Name of pool1first', $application);
        $this->assertPageReadsSettings('', '44', $application);
    }
}
