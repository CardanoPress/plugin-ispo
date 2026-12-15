<?php

/**
 * @package ThemePlate
 */

namespace Tests\Integration;

use CardanoPress\Foundation\AbstractApplication;
use PBWebDev\CardanoPress\Blockfrost;
use PBWebDev\CardanoPress\ISPO\Admin;
use PBWebDev\CardanoPress\ISPO\PoolManager;
use Tests\LoadDependencies;
use Tests\StubsChain;

/**
 * The pool details refresh can run on init before an older core has set its Project IDs, while core 2.0
 * sets its API Keys itself. Loading the core plugin defines cardanoPress() for good, so each case runs
 * in its own process.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class PoolProjectIdsTest extends \WP_UnitTestCase
{
    use LoadDependencies;
    use StubsChain;

    private const POOL = 'pool1test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadDependencies();
        $this->stubChain(static function (string $endpoint): array {
            $data = '/metadata' === substr($endpoint, -9) ? ['ticker' => 'TEST'] : ['pool_id' => self::POOL];

            return ['status_code' => 200, 'data' => $data];
        });

        $core = dirname(__DIR__, 2) . '/.cache/cardanopress/';

        require_once $core . 'dependencies/vendor/autoload_packages.php';
        require_once $core . 'cardanopress.php';
        update_option('cardanopress', ['blockfrost_project_id' => ['mainnet' => 'settings-key', 'testnet' => '']]);
        update_option(Admin::OPTION_KEY, ['settings' => [['pool_id' => self::POOL, 'network' => 'mainnet']]]);
        require_once dirname(__DIR__, 2) . '/cardanopress-ispo.php';
    }

    protected function tearDown(): void
    {
        $this->unstubChain();

        parent::tearDown();
    }

    /** Reports the loaded core plugin as another version, the only thing the refresh tells the cores apart by. */
    private function coreReports(string $version): void
    {
        $data = new \ReflectionProperty(AbstractApplication::class, 'data');
        $data->setValue(cardanoPress(), ['Version' => $version] + $data->getValue(cardanoPress()));
    }

    public function test_beside_core_older_than_2_0_the_refresh_reads_the_project_ids_from_its_settings(): void
    {
        $this->assertTrue(version_compare(cardanoPress()->getData('Version'), '2.0.0', '<'));
        $this->assertSame('', Blockfrost::getProjectId('mainnet'));

        $data = PoolManager::updateData();

        $this->assertSame('settings-key', Blockfrost::getProjectId('mainnet'));
        $this->assertCount(2, $this->chainRequests);
        $this->assertSame(['pool_id' => self::POOL, 'ticker' => 'TEST'], $data[self::POOL]);
    }

    public function test_beside_core_2_0_the_refresh_leaves_the_api_keys_to_core(): void
    {
        $this->coreReports('2.0.0');
        Blockfrost::useProjectIds('core-key', '');

        $data = PoolManager::updateData();

        $this->assertSame('core-key', Blockfrost::getProjectId('mainnet'));
        $this->assertCount(2, $this->chainRequests);
        $this->assertSame(['pool_id' => self::POOL, 'ticker' => 'TEST'], $data[self::POOL]);
    }
}
