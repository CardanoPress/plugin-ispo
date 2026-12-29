<?php

/**
 * @package ThemePlate
 */

namespace Tests\Integration;

use PBWebDev\CardanoPress\ISPO\Admin;
use PBWebDev\CardanoPress\ISPO\Manager;
use PBWebDev\CardanoPress\ISPO\PoolManager;
use Tests\LoadDependencies;
use Tests\StubsChain;

/**
 * Loading the core plugin defines cardanoPress() for good, so each case runs in its own process.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class PoolNetworkTest extends \WP_UnitTestCase
{
    use LoadDependencies;
    use StubsChain;

    private const POOL = 'pool1test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadDependencies();
        $this->stubChain(static function (): array {
            return ['status_code' => 200, 'data' => ['pool_id' => self::POOL]];
        });

        $core = dirname(__DIR__, 2) . '/.cache/cardanopress/';

        require_once $core . 'dependencies/vendor/autoload_packages.php';
        require_once $core . 'cardanopress.php';
        update_option('cardanopress', [
            'blockfrost_project_id' => ['mainnet' => 'mainnet-key', 'testnet' => 'testnet-key'],
        ]);
    }

    protected function tearDown(): void
    {
        $this->unstubChain();

        parent::tearDown();
    }

    /** @param array<string, ?string> $network */
    private function loadWithPool(array $network): void
    {
        update_option(Admin::OPTION_KEY, ['settings' => [['pool_id' => self::POOL] + $network]]);
        require_once dirname(__DIR__, 2) . '/cardanopress-ispo.php';
    }

    /** @return string[] */
    private function networksAskedByTheRefresh(): array
    {
        PoolManager::updateData();

        return array_column($this->chainRequests, 'projectId');
    }

    /**
     * The query arguments of the Start Process link that the settings page shows for the pool.
     *
     * @return array<mixed>
     */
    private function exportButtonQuery(): array
    {
        remove_all_actions('init');
        cpISPO()->setupHooks();
        do_action('init');

        ob_start();
        do_action('themeplate_settings_' . Admin::OPTION_KEY . '_side');

        preg_match('/href="([^"]*' . self::POOL . '[^"]*)"/', (string) ob_get_clean(), $link);
        parse_str((string) wp_parse_url(html_entity_decode($link[1] ?? ''), PHP_URL_QUERY), $query);

        return $query;
    }

    /** @return array<string, array{array<string, ?string>}> */
    public static function for_unsaved_networks(): array
    {
        return [
            'missing' => [[]],
            'null' => [['network' => null]],
            'empty' => [['network' => '']],
        ];
    }

    /**
     * @dataProvider for_unsaved_networks
     * @param array<string, ?string> $network
     */
    public function test_a_pool_saved_without_a_network_reads_as_mainnet(array $network): void
    {
        $this->loadWithPool($network);

        $this->assertSame('mainnet', Manager::getSettings(0)['network']);
        $this->assertSame('mainnet', Manager::getSettings()[0]['network']);
    }

    /**
     * @dataProvider for_unsaved_networks
     * @param array<string, ?string> $network
     */
    public function test_the_refresh_asks_mainnet_for_a_pool_saved_without_a_network(array $network): void
    {
        $this->loadWithPool($network);

        $this->assertSame(['mainnet-key', 'mainnet-key'], $this->networksAskedByTheRefresh());
    }

    /**
     * @dataProvider for_unsaved_networks
     * @param array<string, ?string> $network
     */
    public function test_the_export_button_names_mainnet_for_a_pool_saved_without_a_network(array $network): void
    {
        $this->loadWithPool($network);

        $this->assertSame('mainnet', $this->exportButtonQuery()['network'] ?? null);
    }

    public function test_a_testnet_pool_stays_on_testnet(): void
    {
        $this->loadWithPool(['network' => 'testnet']);

        $this->assertSame('testnet', Manager::getSettings(0)['network']);
        $this->assertSame('testnet', Manager::getSettings()[0]['network']);
        $this->assertSame(['testnet-key', 'testnet-key'], $this->networksAskedByTheRefresh());
        $this->assertSame('testnet', $this->exportButtonQuery()['network'] ?? null);
    }

    public function test_the_refresh_asks_nothing_without_a_saved_pool(): void
    {
        delete_option(Admin::OPTION_KEY);
        require_once dirname(__DIR__, 2) . '/cardanopress-ispo.php';

        $this->assertSame([], $this->networksAskedByTheRefresh());
    }
}
