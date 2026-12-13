<?php

/**
 * @package ThemePlate
 */

namespace Tests\Integration;

use PBWebDev\CardanoPress\Blockfrost;
use PBWebDev\CardanoPress\ISPO\Actions;
use PBWebDev\CardanoPress\ISPO\Admin;
use PBWebDev\CardanoPress\ISPO\Application;
use PBWebDev\CardanoPress\ISPO\Manager;
use Tests\LoadDependencies;
use Tests\StubsChain;
use WP_User;

class RewardsTest extends \WP_UnitTestCase
{
    use LoadDependencies;
    use StubsChain;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadDependencies();

        if (! defined('CARDANOPRESS_FILE')) {
            define('CARDANOPRESS_FILE', dirname(__DIR__, 2) . '/cardanopress-ispo.php');
        }

        new Application(CARDANOPRESS_FILE);

        update_option(Admin::OPTION_KEY, [
            'settings' => [
                [
                    'pool_id' => 'pool1test',
                    'network' => 'testnet',
                    'ration' => 1,
                    'multiplier' => 1,
                    'commence' => 400,
                    'conclude' => 600,
                ],
            ],
        ]);
    }

    protected function tearDown(): void
    {
        $this->unstubChain();
        Blockfrost::useProjectIds('', '');

        parent::tearDown();
    }

    /** @return array<string, array{0: array<string, int|null>, 1: float}> */
    public static function for_rewards_dates(): array
    {
        // The settings page saves a cleared epoch without its key; a row migrated from before 1.3.0 may hold null.
        return [
            'saved dates' => [['commence' => 400, 'conclude' => 600], 0.11],
            'blank commence' => [['conclude' => 600], 0.05],
            'blank conclude' => [['commence' => 400], 0.05],
            'both blank' => [[], 0.05],
            'migrated null commence' => [['commence' => null, 'conclude' => 600], 0.05],
        ];
    }

    /**
     * @dataProvider for_rewards_dates
     * @param array<string, int|null> $dates
     */
    public function test_tracking_pays_no_epochs_of_a_pool_with_a_blank_date(array $dates, float $expected): void
    {
        $this->stubDelegation($dates);

        $this->assertEqualsWithDelta($expected, Manager::getRewards('stake_test1uq', 'testnet'), 0.000001);
    }

    /**
     * @dataProvider for_rewards_dates
     * @param array<string, int|null> $dates
     */
    public function test_wallet_login_pays_no_epochs_of_a_pool_with_a_blank_date(array $dates, float $expected): void
    {
        $this->stubDelegation($dates);
        Blockfrost::useProjectIds('', 'preprodstub');

        $userId = self::factory()->user->create();
        update_user_meta($userId, 'cardanopress_connected_network', 'testnet');
        update_user_meta($userId, 'cardanopress_connected_stake', 'stake_test1uq');

        (new Actions())->getAccountDetails(new WP_User($userId));

        $this->assertEqualsWithDelta(
            $expected,
            (float) get_user_meta($userId, 'cp_ispo_calculated_rewards', true),
            0.000001
        );
    }

    /**
     * Delegated to pool1test, with the dates under test, after 5 epochs in pool1other (400-600) and 6 in pool1test
     * up to the latest epoch, 410. The history runs one epoch past it, as the next epoch's snapshot is taken.
     * Every epoch that has begun pays 1% of 1 ADA.
     *
     * @param array<string, int|null> $dates
     */
    private function stubDelegation(array $dates): void
    {
        update_option(Admin::OPTION_KEY, [
            'settings' => [
                ['pool_id' => 'pool1test', 'network' => 'testnet', 'ration' => 1, 'multiplier' => 1] + $dates,
                [
                    'pool_id' => 'pool1other',
                    'network' => 'testnet',
                    'ration' => 1,
                    'multiplier' => 1,
                    'commence' => 400,
                    'conclude' => 600,
                ],
            ],
        ]);

        $this->stubChain(static function (string $endpoint): array {
            if ('accounts/stake_test1uq' === $endpoint) {
                return [
                    'status_code' => 200,
                    'data' => ['active' => true, 'pool_id' => 'pool1test', 'controlled_amount' => '1000000'],
                ];
            }

            if ('accounts/stake_test1uq/history' === $endpoint) {
                return [
                    'status_code' => 200,
                    'data' => array_map(static function (int $epoch): array {
                        $pool = $epoch < 405 ? 'pool1other' : 'pool1test';

                        return ['active_epoch' => $epoch, 'amount' => '1000000', 'pool_id' => $pool];
                    }, range(400, 411)),
                ];
            }

            return ['status_code' => 200, 'data' => ['epoch' => 410]];
        });
    }

    public function test_rewards_count_every_page_of_the_account_history(): void
    {
        $this->stubChain(static function (string $endpoint, array $query): array {
            if ('accounts/stake_test1uq' === $endpoint) {
                return [
                    'status_code' => 200,
                    'data' => ['active' => true, 'pool_id' => 'pool1test', 'controlled_amount' => '0'],
                ];
            }

            if ('accounts/stake_test1uq/history' === $endpoint) {
                $first = 1 === $query['page'] ? 400 : 500;
                $count = 1 === $query['page'] ? 100 : 50;

                return [
                    'status_code' => 200,
                    'data' => array_map(static function (int $epoch): array {
                        return ['active_epoch' => $epoch, 'amount' => '1000000', 'pool_id' => 'pool1test'];
                    }, range($first, $first + $count - 1)),
                ];
            }

            return ['status_code' => 200, 'data' => ['epoch' => 700]];
        });

        $rewards = Manager::getRewards('stake_test1uq', 'testnet');

        // 150 qualifying epochs, each 1% of 1 ADA.
        $this->assertEqualsWithDelta(1.5, $rewards, 0.000001);
        $this->assertSame([1, 2], array_column(array_column(array_filter(
            $this->chainRequests,
            static fn (array $request): bool => 'accounts/stake_test1uq/history' === $request['endpoint']
        ), 'query'), 'page'));
    }

    /** @return array<string, array{0: int|null, 1: int, 2: float}> */
    public static function for_latest_epochs(): array
    {
        // Pool 400-600. The history ends at the latest epoch, or one past it once the next snapshot is taken.
        // With the latest epoch unknown, every history row of the pool's epochs counts.
        return [
            'before commence' => [399, 399, 0.0],
            'before commence, next snapshot taken' => [399, 400, 0.0],
            'at commence' => [400, 400, 0.01],
            'at commence, next snapshot taken' => [400, 401, 0.01],
            'mid-offering' => [500, 500, 1.01],
            'mid-offering, next snapshot taken' => [500, 501, 1.01],
            'at conclude' => [600, 600, 2.01],
            'at conclude, next snapshot taken' => [600, 601, 2.01],
            'after conclude' => [601, 601, 2.01],
            'after conclude, next snapshot taken' => [601, 602, 2.01],
            'latest epoch unknown' => [null, 501, 1.02],
        ];
    }

    /** @dataProvider for_latest_epochs */
    public function test_rewards_count_each_begun_epoch_of_the_offering_once(
        ?int $latest,
        int $last,
        float $expected
    ): void {
        $this->stubChain(static function (string $endpoint, array $query) use ($latest, $last): array {
            if ('accounts/stake_test1uq' === $endpoint) {
                // A live stake that differs from the history, so a second count of an epoch shows.
                return [
                    'status_code' => 200,
                    'data' => ['active' => true, 'pool_id' => 'pool1test', 'controlled_amount' => '5000000'],
                ];
            }

            if ('accounts/stake_test1uq/history' === $endpoint) {
                $history = array_map(static function (int $epoch): array {
                    return ['active_epoch' => $epoch, 'amount' => '1000000', 'pool_id' => 'pool1test'];
                }, range(390, $last));

                return ['status_code' => 200, 'data' => array_slice($history, ($query['page'] - 1) * 100, 100)];
            }

            if (null === $latest) {
                return ['status_code' => 500, 'data' => []];
            }

            return ['status_code' => 200, 'data' => ['epoch' => $latest]];
        });

        $epochs = [];

        add_action('cp-ispo-qualified_epoch_for_rewards', static function (int $epoch) use (&$epochs): void {
            $epochs[] = $epoch;
        });

        $rewards = Manager::getRewards('stake_test1uq', 'testnet');
        $end = min($latest ?? $last, 600);

        $this->assertEqualsWithDelta($expected, $rewards, 0.000001);
        $this->assertSame($end < 400 ? [] : range(400, $end), $epochs);
    }
}
