<?php

/**
 * @package ThemePlate
 */

namespace Tests\Integration;

use PBWebDev\CardanoPress\ISPO\Admin;
use PBWebDev\CardanoPress\ISPO\Application;
use PBWebDev\CardanoPress\ISPO\Manager;
use Tests\LoadDependencies;
use Tests\StubsChain;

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

        parent::tearDown();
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
}
