<?php

/**
 * @package ThemePlate
 */

namespace Tests\Integration;

use Exception;
use PBWebDev\CardanoPress\Blockfrost;
use PBWebDev\CardanoPress\ISPO\Admin;
use PBWebDev\CardanoPress\ISPO\Application;
use PBWebDev\CardanoPress\ISPO\Exporter;
use PBWebDev\CardanoPress\ISPO\Installer;
use Tests\LoadDependencies;
use Tests\StubsChain;

class ExporterTest extends \WP_UnitTestCase
{
    use LoadDependencies;
    use StubsChain;

    private const LIMITED = 'An epoch passed the export page limit, so no file was exported.'
        . ' Raise it with the cp-ispo-max_pagination_pages filter.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadDependencies();

        if (! defined('CARDANOPRESS_FILE')) {
            define('CARDANOPRESS_FILE', dirname(__DIR__, 2) . '/cardanopress-ispo.php');
        }

        new class (CARDANOPRESS_FILE) extends Application {
            public function isReady(): bool
            {
                return true;
            }
        };

        update_option(Admin::OPTION_KEY, [
            'settings' => [
                [
                    'pool_id' => 'pool1test',
                    'network' => 'testnet',
                    'ration' => 1,
                    'multiplier' => 1,
                    'commence' => 400,
                    'conclude' => 401,
                ],
            ],
        ]);
    }

    protected function tearDown(): void
    {
        $this->unstubChain();
        remove_all_filters('cp-ispo-max_pagination_pages');
        remove_all_filters('cp-ispo-export_csv_data');
        $_GET = [];
        $_REQUEST = [];

        parent::tearDown();
    }

    public function test_doAction_requires_manage_options(): void
    {
        $userId = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($userId);

        $_REQUEST['nonce'] = wp_create_nonce(Exporter::ACTION);
        $_GET['pool'] = 'test_pool';

        $this->expectException(\WPDieException::class);
        $this->expectExceptionCode(403);

        $exporter = new Exporter(Application::getInstance()->logger('exporter'));
        $exporter->doAction();
    }

    /**
     * Writer::output() sends headers, which fail once PHPUnit has printed anything.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_complete_export_delivers_the_csv(): void
    {
        $this->stubStakes([
            400 => [self::page(0, 100, 1000000), self::page(100, 2, 3000000)],
            401 => [self::page(0, 1, 2000000)],
        ]);

        $this->assertSame(
            ['code' => 200, 'message' => '', 'output' => $this->fixture('export-complete.csv')],
            $this->export()
        );
        $this->assertSame(
            ['400:1', '400:2', '401:1'],
            $this->requestedPages()
        );
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_export_pays_a_missing_ratio_and_multiplier_at_their_defaults(): void
    {
        update_option(Admin::OPTION_KEY, [
            'settings' => [
                [
                    'pool_id' => 'pool1test',
                    'network' => 'testnet',
                    'commence' => 400,
                    'conclude' => 401,
                ],
            ],
        ]);
        $this->stubStakes([
            400 => [self::page(0, 100, 1000000), self::page(100, 2, 3000000)],
            401 => [self::page(0, 1, 2000000)],
        ]);

        $this->assertSame(
            ['code' => 200, 'message' => '', 'output' => $this->fixture('export-complete.csv')],
            $this->export()
        );
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_export_treats_a_404_as_an_empty_page(): void
    {
        $this->stubStakes([
            400 => [self::page(0, 100, 1000000), self::status(404)],
            401 => [self::status(404)],
        ]);

        $this->assertSame(
            ['code' => 200, 'message' => '', 'output' => $this->fixture('export-404.csv')],
            $this->export()
        );
        $this->assertSame(['400:1', '400:2', '401:1'], $this->requestedPages());
    }

    /** @return array<string, array{0: int}> */
    public static function for_failed_requests(): array
    {
        return [
            'rate limited' => [429],
            'unauthorized' => [401],
            'server error' => [500],
            'unavailable' => [503],
            'bad gateway' => [502],
        ];
    }

    /**
     * Run apart like the success tests, so a CSV sent before the abort would show in the output.
     *
     * @dataProvider for_failed_requests
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_failed_request_aborts_the_export(int $status): void
    {
        $this->stubStakes([
            400 => [self::page(0, 100, 1000000), self::status($status)],
            401 => [self::page(0, 1, 2000000)],
        ]);

        $this->assertSame(
            [
                'code' => 502,
                'message' => 'Could not read the chain data, so no file was exported. Please try again later.',
                'output' => '',
            ],
            $this->export()
        );
        $this->assertSame(['400:1', '400:2'], $this->requestedPages());
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_export_within_the_page_limit_delivers_the_csv(): void
    {
        add_filter('cp-ispo-max_pagination_pages', static fn (): int => 2);
        $this->stubStakes([
            400 => [self::page(0, 100, 1000000), self::page(100, 40, 1000000)],
            401 => [self::page(0, 1, 1000000)],
        ]);

        $response = $this->export();

        $this->assertSame([200, ''], [$response['code'], $response['message']]);
        $this->assertCount(141, explode("\n", trim($response['output'])));
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_reaching_the_page_limit_aborts_the_export(): void
    {
        add_filter('cp-ispo-max_pagination_pages', static fn (): int => 2);
        $this->stubStakes([
            400 => [self::page(0, 100, 1000000), self::page(100, 100, 1000000)],
            401 => [self::page(0, 1, 1000000)],
        ]);

        $this->assertSame(
            [
                'code' => 502,
                'message' => self::LIMITED,
                'output' => '',
            ],
            $this->export()
        );
        $this->assertSame(['400:1', '400:2'], $this->requestedPages());
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_export_page_limit_defaults_to_1000_pages(): void
    {
        // Every page is full, so only the limit ends the epoch.
        $this->stubChain(static function (): array {
            return self::page(0, 100, 1000000);
        });

        $this->assertSame(
            [
                'code' => 502,
                'message' => self::LIMITED,
                'output' => '',
            ],
            $this->export()
        );
        $this->assertCount(1000, $this->chainRequests);
        $this->assertSame('400:1000', $this->requestedPages()[999]);
    }

    /** @return array<string, array{0: array<string, int|null>}> */
    public static function for_blank_dates(): array
    {
        // The settings page saves a cleared epoch without its key; a row migrated from before 1.3.0 may hold null.
        return [
            'blank commence' => [['conclude' => 401]],
            'blank conclude' => [['commence' => 400]],
            'both blank' => [[]],
            'migrated null commence' => [['commence' => null, 'conclude' => 401]],
        ];
    }

    /**
     * @dataProvider for_blank_dates
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     * @param array<string, int|null> $dates
     */
    public function test_a_pool_with_a_blank_date_exports_no_epochs(array $dates): void
    {
        update_option(Admin::OPTION_KEY, [
            'settings' => [
                ['pool_id' => 'pool1test', 'network' => 'testnet', 'ration' => 1, 'multiplier' => 1] + $dates,
            ],
        ]);
        $this->stubStakes([
            400 => [self::page(0, 1, 1000000)],
            401 => [self::page(0, 1, 1000000)],
        ]);

        $this->assertSame(
            ['code' => 200, 'message' => '', 'output' => "stake_address,total_amount,total_reward\n"],
            $this->export()
        );
        $this->assertSame([], $this->requestedPages());
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_other_failure_aborts_the_export(): void
    {
        add_filter('cp-ispo-export_csv_data', static function (array $data): array {
            if ([] !== $data) {
                throw new Exception('Filter failed');
            }

            return $data;
        });
        $this->stubStakes([
            400 => [self::page(0, 1, 1000000)],
            401 => [self::page(0, 1, 1000000)],
        ]);

        $this->assertSame(
            [
                'code' => 500,
                'message' => 'The export failed, so no file was exported. Please try again.',
                'output' => '',
            ],
            $this->export()
        );
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_a_mainnet_pool_upgraded_from_before_1_3_0_exports_without_saving_the_settings(): void
    {
        // The settings as 1.2.0 stored them.
        update_option(Admin::OPTION_KEY, [
            'allocated_tokens' => '1000',
            'delegation_pool_id' => ['mainnet' => 'pool1test', 'testnet' => 'pool1other'],
            'rewards_ration' => '1',
            'rewards_minimum' => '1',
            'rewards_maximum' => '10',
            'rewards_commence' => '400',
            'rewards_conclude' => '401',
            'rewards_multiplier' => '1',
        ]);
        update_option('cp_ispo_version', '1.2.0');

        $installer = new Installer(Application::getInstance());
        $installer->setupHooks();
        $installer->maybeDoUpgrades();

        $upgraded = get_option(Admin::OPTION_KEY)['settings'];

        $this->assertSame(['pool1test', 'pool1other'], array_column($upgraded, 'pool_id'));
        $this->assertSame([], array_column($upgraded, 'network'));

        $this->stubNetworks(['mainnet-key' => 'stake1u', 'testnet-key' => 'stake_test1u']);

        $this->assertSame(
            [
                'code' => 200,
                'message' => '',
                'output' => "stake_address,total_amount,total_reward,amount_400,reward_400,amount_401,reward_401\n"
                    . "stake1u,6000000000,60,3000000000,30,3000000000,30\n",
            ],
            $this->export()
        );
        $this->assertSame(['400:1', '401:1'], $this->requestedPages());
        $this->assertSame(['mainnet-key', 'mainnet-key'], array_column($this->chainRequests, 'projectId'));
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_a_testnet_pool_is_exported_from_testnet(): void
    {
        $this->stubNetworks(['mainnet-key' => 'stake1u', 'testnet-key' => 'stake_test1u']);

        $response = $this->export();

        $this->assertSame([200, ''], [$response['code'], $response['message']]);
        $this->assertStringContainsString("\nstake_test1u,6000000000,60,", $response['output']);
        $this->assertSame(['testnet-key', 'testnet-key'], array_column($this->chainRequests, 'projectId'));
    }

    /**
     * Gives each network its own project ID and one delegator per epoch.
     *
     * @param array<string, string> $delegators
     */
    private function stubNetworks(array $delegators): void
    {
        $this->stubChain(static function (string $endpoint, array $query, string $projectId) use ($delegators): array {
            return [
                'status_code' => 200,
                'data' => [['stake_address' => $delegators[$projectId], 'amount' => 3000000000]],
            ];
        });
        Blockfrost::useProjectIds('mainnet-key', 'testnet-key');
    }

    /** @return array{code: int, message: string, output: string} */
    private function export(): array
    {
        $userId = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($userId);

        $_REQUEST['nonce'] = wp_create_nonce(Exporter::ACTION);
        $_GET['pool'] = 'pool1test';
        $die = null;

        ob_start();

        try {
            (new Exporter(Application::getInstance()->logger('exporter')))->doAction();
        } catch (\WPDieException $exception) {
            $die = $exception;
        } finally {
            $output = (string) ob_get_clean();
        }

        if (null === $die) {
            $this->fail('doAction() did not end the request');
        }

        return [
            'code' => $die->getCode(),
            'message' => $die->getMessage(),
            'output' => $output,
        ];
    }

    /** @param array<int, array<int, array{status_code: int, data: mixed}>> $epochs */
    private function stubStakes(array $epochs): void
    {
        $this->stubChain(static function (string $endpoint, array $query) use ($epochs): array {
            $epoch = (int) explode('/', $endpoint)[1];

            // An unplanned request gets a status no test expects, so it shows up as a failed assertion.
            return $epochs[$epoch][$query['page'] - 1] ?? self::status(418);
        });
    }

    /** @return string[] */
    private function requestedPages(): array
    {
        return array_map(static function (array $request): string {
            return explode('/', $request['endpoint'])[1] . ':' . $request['query']['page'];
        }, $this->chainRequests);
    }

    /** @return array{status_code: int, data: array<int, array{stake_address: string, amount: int}>} */
    private static function page(int $first, int $count, int $amount): array
    {
        return [
            'status_code' => 200,
            'data' => array_map(static function (int $index) use ($amount): array {
                return ['stake_address' => sprintf('stake_test1u%03d', $index), 'amount' => $amount];
            }, range($first, $first + $count - 1)),
        ];
    }

    /** @return array{status_code: int, data: array{}} */
    private static function status(int $code): array
    {
        return ['status_code' => $code, 'data' => []];
    }

    private function fixture(string $name): string
    {
        return (string) file_get_contents(dirname(__DIR__) . '/Fixtures/' . $name);
    }
}
