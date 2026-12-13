<?php

/**
 * @package ThemePlate
 */

namespace Tests\Integration;

use PBWebDev\CardanoPress\ISPO\Admin;
use PBWebDev\CardanoPress\ISPO\Application;
use Tests\LoadDependencies;
use Tests\StubsChain;

/**
 * Loading the core plugin defines cardanoPress() for good, and delegationPool() keeps its data in a static,
 * so each case runs in its own process.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class PoolStakeAmountsTest extends \WP_UnitTestCase
{
    use LoadDependencies;
    use StubsChain;

    private const POOL_ID = 'pool1test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadDependencies();
        update_option(Admin::OPTION_KEY, ['settings' => [['pool_id' => self::POOL_ID, 'network' => 'mainnet']]]);
        update_option('cardanopress', ['blockfrost_project_id' => ['mainnet' => 'key', 'testnet' => '']]);
    }

    protected function tearDown(): void
    {
        $this->unstubChain();

        parent::tearDown();
    }

    public function test_delegation_pool_passes_the_stake_amounts_through_as_strings(): void
    {
        // The provider sends lovelace amounts as JSON strings.
        $this->stubChain(static function (string $endpoint): array {
            $body = '/metadata' === substr($endpoint, -9) ? '{}' : '{"pool_id":"pool1test","live_stake":"6900000000",'
                . '"active_stake":"4200000000","declared_pledge":"5000000000","live_pledge":"5000000001",'
                . '"fixed_cost":"340000000"}';

            return ['status_code' => 200, 'data' => json_decode($body, true)];
        });

        $core = dirname(__DIR__, 2) . '/.cache/cardanopress/';

        require_once $core . 'dependencies/vendor/autoload_packages.php';
        require_once $core . 'cardanopress.php';

        $pool = (new Application(dirname(__DIR__, 2) . '/cardanopress-ispo.php'))->delegationPool();

        $this->assertSame('6900000000', $pool['live_stake']);
        $this->assertSame('4200000000', $pool['active_stake']);
        $this->assertSame('5000000000', $pool['declared_pledge']);
        $this->assertSame('5000000001', $pool['live_pledge']);
        $this->assertSame('340000000', $pool['fixed_cost']);
    }
}
