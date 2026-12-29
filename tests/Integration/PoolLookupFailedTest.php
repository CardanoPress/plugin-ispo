<?php

/**
 * @package ThemePlate
 */

namespace Tests\Integration;

use PBWebDev\CardanoPress\ISPO\Admin;
use PBWebDev\CardanoPress\ISPO\Application;
use PBWebDev\CardanoPress\ISPO\PoolManager;
use Tests\LoadDependencies;
use Tests\StubsChain;

/**
 * Loading the core plugin defines cardanoPress() for good, and delegationPool() keeps its data in a static,
 * so each case runs in its own process.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class PoolLookupFailedTest extends \WP_UnitTestCase
{
    use LoadDependencies;
    use StubsChain;

    private const POOL_ID = 'pool1test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadDependencies();
        update_option(Admin::OPTION_KEY, ['settings' => [['pool_id' => self::POOL_ID, 'network' => 'mainnet']]]);
    }

    protected function tearDown(): void
    {
        $this->unstubChain();

        parent::tearDown();
    }

    private function boot(string $apiKey): Application
    {
        update_option('cardanopress', ['blockfrost_project_id' => ['mainnet' => $apiKey, 'testnet' => '']]);

        $core = dirname(__DIR__, 2) . '/.cache/cardanopress/';

        require_once $core . 'dependencies/vendor/autoload_packages.php';
        require_once $core . 'cardanopress.php';

        return new Application(dirname(__DIR__, 2) . '/cardanopress-ispo.php');
    }

    /** @return array<string, mixed> */
    private static function savedPoolOnly(): array
    {
        return array_merge(PoolManager::DATA_STRUCTURE, ['pool_id' => self::POOL_ID]);
    }

    public function test_delegation_pool_keeps_the_saved_pool_id_without_an_api_key(): void
    {
        $this->stubChain(static function (): array {
            return ['status_code' => 200, 'data' => []];
        });

        $pool = $this->boot('')->delegationPool();

        $this->assertSame([], $this->chainRequests);
        $this->assertSame(self::savedPoolOnly(), $pool);
    }

    public function test_delegation_pool_keeps_the_saved_pool_id_when_the_lookup_fails(): void
    {
        $this->stubChain(static function (): array {
            return ['status_code' => 500, 'data' => ['status_code' => 500, 'error' => 'Internal Server Error']];
        });

        $pool = $this->boot('key')->delegationPool();

        $this->assertCount(2, $this->chainRequests);
        $this->assertSame(self::savedPoolOnly(), $pool);
    }

    public function test_delegation_pool_keeps_the_saved_pool_id_with_pool_data_cached_before_it_was_saved(): void
    {
        update_option('cp-ispo-pool-data', []);
        update_option('tcs_cp-ispo-pool-data', time() + HOUR_IN_SECONDS, false);

        $this->assertSame(self::savedPoolOnly(), $this->boot('key')->delegationPool());
    }

    public function test_delegation_pool_is_the_first_saved_pool_for_a_showcase_pool_that_is_no_longer_saved(): void
    {
        update_option('cp-ispo-pool-data', []);
        update_option('tcs_cp-ispo-pool-data', time() + HOUR_IN_SECONDS, false);

        $page = self::factory()->post->create(['post_type' => 'page']);
        update_post_meta($page, Admin::OPTION_KEY . '_pool_id', 'pool1removed');
        $GLOBALS['post'] = get_post($page);

        $this->assertSame(self::savedPoolOnly(), $this->boot('key')->delegationPool());
    }
}
