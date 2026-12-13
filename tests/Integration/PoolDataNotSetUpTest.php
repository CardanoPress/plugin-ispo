<?php

/**
 * @package ThemePlate
 */

namespace Tests\Integration;

use CardanoPress\Dependencies\Psr\Log\NullLogger;
use PBWebDev\CardanoPress\ISPO\Admin;
use PBWebDev\CardanoPress\ISPO\Application;
use PBWebDev\CardanoPress\ISPO\PoolManager;
use Tests\LoadDependencies;

class PoolDataNotSetUpTest extends \WP_UnitTestCase
{
    use LoadDependencies;

    private const CACHE_KEY = 'cp-ispo-pool-data';

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadDependencies();
        delete_option(Admin::OPTION_KEY);
    }

    /**
     * The site as an earlier release leaves it: pool data cached as a string, not yet expired.
     *
     * @param mixed $value
     */
    private function cachePoolData($value): void
    {
        update_option(self::CACHE_KEY, $value);
        update_option('tcs_' . self::CACHE_KEY, time() + HOUR_IN_SECONDS, false);
    }

    private function storedPoolData(): ?string
    {
        global $wpdb;

        return $wpdb->get_var($wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
            self::CACHE_KEY
        ));
    }

    private function boot(bool $ready): Application
    {
        $file = dirname(__DIR__, 2) . '/cardanopress-ispo.php';

        if ($ready) {
            new Application($file);
        } else {
            new class ($file) extends Application {
                public function isReady(): bool
                {
                    return false;
                }
            };
        }

        return Application::getInstance();
    }

    public function test_pool_data_from_a_cache_left_as_a_string_reads_as_empty(): void
    {
        $this->cachePoolData(null);

        $this->assertSame('', get_option(self::CACHE_KEY));
        $this->assertSame([], (new PoolManager(new NullLogger()))->getData());
    }

    public function test_pool_data_is_cached_as_an_array_when_nothing_is_set_up(): void
    {
        $this->boot(false);

        $this->assertSame([], (new PoolManager(new NullLogger()))->getData());
        $this->assertSame(serialize([]), $this->storedPoolData());
    }

    /**
     * Loading the core plugin defines cardanoPress() for good, so the case runs in its own process.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_pool_data_is_cached_as_an_array_when_no_row_has_a_pool_id(): void
    {
        $core = dirname(__DIR__, 2) . '/.cache/cardanopress/';

        require_once $core . 'dependencies/vendor/autoload_packages.php';
        require_once $core . 'cardanopress.php';
        update_option(Admin::OPTION_KEY, ['settings' => [['network' => 'mainnet']]]);

        $this->assertTrue($this->boot(true)->isReady());
        $this->assertSame([], (new PoolManager(new NullLogger()))->getData());
        $this->assertSame(serialize([]), $this->storedPoolData());
    }

    /**
     * delegationPool() keeps its data in a static, so each case runs in its own process.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_delegation_pool_is_the_empty_structure_without_pool_data(): void
    {
        $this->cachePoolData(null);

        $this->assertSame(PoolManager::DATA_STRUCTURE, $this->boot(true)->delegationPool());
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_delegation_pool_fills_fields_the_chain_provider_did_not_return(): void
    {
        $partial = ['pool_id' => 'pool1test', 'hex' => 'abcd'];
        $this->cachePoolData(['pool1test' => $partial]);

        $pool = $this->boot(true)->delegationPool();

        $this->assertSame(array_merge(PoolManager::DATA_STRUCTURE, $partial), $pool);
    }

    /**
     * A pool's registered metadata can be null, and the Chain Provider passes it through.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_delegation_pool_keeps_null_pool_metadata(): void
    {
        $metadata = ['url', 'hash', 'ticker', 'name', 'description', 'homepage'];
        $row = array_merge(['pool_id' => 'pool1test', 'hex' => 'abcd'], array_fill_keys($metadata, null));
        $this->cachePoolData(['pool1test' => $row]);

        $pool = $this->boot(true)->delegationPool();

        $this->assertSame(array_keys(PoolManager::DATA_STRUCTURE), array_keys($pool));

        foreach ($metadata as $key) {
            $this->assertNull($pool[$key], $key);
        }
    }

    public function test_allocated_tokens_are_empty_when_not_set(): void
    {
        $this->assertSame('', $this->boot(true)->component(false)->allocatedTokens());
    }

    public function test_allocated_tokens_are_formatted_when_set(): void
    {
        update_option(Admin::OPTION_KEY, ['settings' => [['allocated_tokens' => '1234567']]]);

        $this->assertSame('1,234,567', $this->boot(true)->component(false)->allocatedTokens());
    }
}
