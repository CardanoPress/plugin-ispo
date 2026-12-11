<?php

/**
 * @package ThemePlate
 */

namespace Tests\Integration;

use CardanoPress\Dependencies\Psr\Log\NullLogger;
use CardanoPress\Dependencies\ThemePlate\Cache\Handlers\DataHandler;
use CardanoPress\Dependencies\ThemePlate\Cache\Storages\OptionsStorage;
use PBWebDev\CardanoPress\ISPO\Admin;
use PBWebDev\CardanoPress\ISPO\PoolManager;
use Tests\LoadDependencies;
use Tests\StubsChain;

/**
 * Loading the core plugin defines cardanoPress() for good, so each case runs in its own process.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class PoolRefreshFailedTest extends \WP_UnitTestCase
{
    use LoadDependencies;
    use StubsChain;

    private const CACHE_KEY = 'cp-ispo-pool-data';
    private const POOL = 'pool1test';
    private const INFO = ['pool_id' => self::POOL, 'hex' => 'abcd', 'live_delegators' => 127];
    private const METADATA = ['pool_id' => self::POOL, 'hex' => 'abcd', 'ticker' => 'TEST', 'name' => 'Test Pool'];
    private const GOOD = self::INFO + self::METADATA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadDependencies();

        $core = dirname(__DIR__, 2) . '/.cache/cardanopress/';

        require_once $core . 'dependencies/vendor/autoload_packages.php';
        require_once $core . 'cardanopress.php';
        update_option('cardanopress', ['blockfrost_project_id' => ['mainnet' => 'key', 'testnet' => '']]);
        update_option(Admin::OPTION_KEY, ['settings' => [['pool_id' => self::POOL, 'network' => 'mainnet']]]);
        require_once dirname(__DIR__, 2) . '/cardanopress-ispo.php';
    }

    /**
     * @param array{status_code: int, data?: mixed} $information
     * @param array{status_code: int, data?: mixed} $metadata
     */
    private function answer(array $information, array $metadata): void
    {
        $this->stubChain(static function (string $endpoint) use ($information, $metadata): array {
            $response = '/metadata' === substr($endpoint, -9) ? $metadata : $information;

            return $response + ['data' => []];
        });
    }

    /**
     * The refresh the background task runs once the stored rows expire.
     *
     * @param array<string, mixed> $rows
     * @return array<string, mixed>
     */
    private function refreshOver(array $rows): array
    {
        update_option(self::CACHE_KEY, $rows);
        update_option('tcs_' . self::CACHE_KEY, time() - 1, false);

        DataHandler::update(OptionsStorage::class, 0, self::CACHE_KEY, [
            'expiration' => PoolManager::EXPIRATION * MINUTE_IN_SECONDS,
            'callback' => [PoolManager::class, 'updateData'],
        ]);

        return get_option(self::CACHE_KEY);
    }

    public function test_a_failed_refresh_keeps_the_last_good_row(): void
    {
        $this->answer(['status_code' => 500], ['status_code' => 500]);

        $this->assertSame([self::POOL => self::GOOD], $this->refreshOver([self::POOL => self::GOOD]));
        $this->assertCount(2, $this->chainRequests);
    }

    public function test_a_partly_failed_refresh_updates_only_what_arrived(): void
    {
        $fresh = ['live_delegators' => 128] + self::INFO;
        $this->answer(['status_code' => 200, 'data' => $fresh], ['status_code' => 429]);

        $this->assertEquals([self::POOL => $fresh + self::METADATA], $this->refreshOver([self::POOL => self::GOOD]));
    }

    public function test_a_successful_refresh_replaces_the_row(): void
    {
        $this->answer(['status_code' => 200, 'data' => self::INFO], ['status_code' => 200, 'data' => []]);

        $this->assertSame([self::POOL => self::INFO], $this->refreshOver([self::POOL => self::GOOD]));
    }

    public function test_a_pool_the_chain_provider_does_not_know_is_cleared(): void
    {
        $this->answer(['status_code' => 404], ['status_code' => 404]);

        $this->assertSame([self::POOL => []], $this->refreshOver([self::POOL => self::GOOD]));
    }

    public function test_a_first_failed_lookup_stores_an_empty_row(): void
    {
        $this->answer(['status_code' => 500], ['status_code' => 500]);

        $this->assertSame([self::POOL => []], (new PoolManager(new NullLogger()))->getData());
        $this->assertSame([self::POOL => []], get_option(self::CACHE_KEY));
    }

    public function test_the_dashboard_leaves_out_the_cardanoscan_link_without_a_hex_id(): void
    {
        update_option(self::CACHE_KEY, [self::POOL => []]);
        update_option('tcs_' . self::CACHE_KEY, time() + HOUR_IN_SECONDS, false);

        ob_start();
        include dirname(__DIR__, 2) . '/templates/page/Dashboard.php';
        $html = (string) ob_get_clean();

        $this->assertStringNotContainsString('title="View on Cardanoscan"', $html);
    }

    public function test_the_dashboard_links_the_pool_on_cardanoscan(): void
    {
        update_option(self::CACHE_KEY, [self::POOL => self::GOOD]);
        update_option('tcs_' . self::CACHE_KEY, time() + HOUR_IN_SECONDS, false);

        ob_start();
        include dirname(__DIR__, 2) . '/templates/page/Dashboard.php';
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('cardanoscan.io/pool/abcd', $html);
    }
}
