<?php

/**
 * @package ThemePlate
 */

namespace Tests\Integration;

use CardanoPress\Dependencies\Psr\Log\NullLogger;
use PBWebDev\CardanoPress\ISPO\Admin;
use PBWebDev\CardanoPress\ISPO\Application;
use PBWebDev\CardanoPress\ISPO\Manager;
use Tests\LoadDependencies;
use Tests\StubsChain;

class RewardsFieldsDefaultsTest extends \WP_UnitTestCase
{
    use LoadDependencies;
    use StubsChain;

    private const ROW = [
        'pool_id' => 'pool1test',
        'network' => 'testnet',
        'allocated_tokens' => '1000000',
        'ration' => '5',
        'minimum' => '10',
        'maximum' => '1000',
        'commence' => '400',
        'conclude' => '405',
        'multiplier' => '1.5',
    ];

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

        delete_option(Admin::OPTION_KEY);
    }

    protected function tearDown(): void
    {
        $this->unstubChain();

        parent::tearDown();
    }

    /**
     * Saves the row through the settings page's sanitize filter, as the admin form does.
     *
     * @param array<string, string> $row
     */
    private function submit(array $row): void
    {
        (new Admin(new NullLogger()))->poolSettings();
        update_option(Admin::OPTION_KEY, ['settings' => [$row]]);
    }

    /**
     * Stores the row as it is, the way a row migrated from before 1.3.0 can hold null.
     *
     * @param array<string, ?string> $row
     */
    private function store(array $row): void
    {
        remove_all_filters('sanitize_option_' . Admin::OPTION_KEY);
        update_option(Admin::OPTION_KEY, ['settings' => [$row]]);
    }

    /** @return array<string, array{string, int}> */
    public static function for_fields(): array
    {
        // The defaults the pool settings form shows for each field.
        return [
            'ration' => ['ration', 1],
            'minimum' => ['minimum', 1],
            'maximum' => ['maximum', 2],
            'multiplier' => ['multiplier', 1],
        ];
    }

    /** @dataProvider for_fields */
    public function test_a_cleared_field_reads_as_its_default(string $field, int $default): void
    {
        $this->submit([$field => ''] + self::ROW);

        $this->assertArrayNotHasKey($field, get_option(Admin::OPTION_KEY)['settings'][0]);
        $this->assertEquals($default, Manager::getSettings(0)[$field]);
        $this->assertEquals($default, Manager::getSettings()[0][$field]);
        $this->assertEquals($default, Application::getInstance()->option('rewards_' . $field));
    }

    /** @dataProvider for_fields */
    public function test_a_null_field_reads_as_its_default(string $field, int $default): void
    {
        $this->store([$field => null] + self::ROW);

        $this->assertEquals($default, Manager::getSettings(0)[$field]);
        $this->assertEquals($default, Application::getInstance()->option('rewards_' . $field));
    }

    /** @dataProvider for_fields */
    public function test_a_saved_field_is_kept(string $field): void
    {
        $this->submit(self::ROW);

        $this->assertSame(self::ROW[$field], Manager::getSettings(0)[$field]);
        $this->assertSame(self::ROW[$field], Application::getInstance()->option('rewards_' . $field));
    }

    /** @return array<string, array{string, float}> */
    public static function for_rewards(): array
    {
        return [
            // Six epochs of 1 ADA: ration 5 and multiplier 1.5 pay 0.075 each.
            'both saved' => ['', 0.45],
            // A missing ration reads as 1 and a missing multiplier as 1, as the form shows them.
            'ration cleared' => ['ration', 0.09],
            'multiplier cleared' => ['multiplier', 0.3],
        ];
    }

    /** @dataProvider for_rewards */
    public function test_rewards_use_the_default_of_a_cleared_field(string $field, float $expected): void
    {
        $row = self::ROW;
        unset($row[$field]);
        $this->store($row);

        $this->stubChain(static function (string $endpoint): array {
            if ('accounts/stake_test1uq' === $endpoint) {
                return [
                    'status_code' => 200,
                    'data' => ['active' => true, 'pool_id' => 'pool1test', 'controlled_amount' => '0'],
                ];
            }

            if ('accounts/stake_test1uq/history' === $endpoint) {
                return [
                    'status_code' => 200,
                    'data' => array_map(static function (int $epoch): array {
                        return ['active_epoch' => $epoch, 'amount' => '1000000', 'pool_id' => 'pool1test'];
                    }, range(400, 405)),
                ];
            }

            return ['status_code' => 200, 'data' => ['epoch' => 700]];
        });

        $this->assertEqualsWithDelta($expected, Manager::getRewards('stake_test1uq', 'testnet'), 0.000001);
    }
}
