<?php

/**
 * @package ThemePlate
 */

namespace Tests\Integration;

use CardanoPress\Dependencies\Psr\Log\NullLogger;
use PBWebDev\CardanoPress\ISPO\Admin;
use Tests\LoadDependencies;

class RewardsAmountsOrderTest extends \WP_UnitTestCase
{
    use LoadDependencies;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadDependencies();

        global $wp_settings_errors;

        $wp_settings_errors = [];
    }

    /** @return array<string, array{0: array<int, array<string, string>>, 1: bool}> */
    public static function for_rewards_amounts(): array
    {
        return [
            'in order' => [[['minimum' => '10', 'maximum' => '1000']], true],
            'equal' => [[['minimum' => '10', 'maximum' => '10']], true],
            'minimum only, within the default maximum' => [[['minimum' => '2']], true],
            'maximum only' => [[['maximum' => '2']], true],
            'neither' => [[[]], true],
            'minimum above the default maximum' => [[['minimum' => '10']], false],
            'maximum below the default minimum' => [[['maximum' => '0.5']], false],
            'compared as numbers' => [[['minimum' => '9', 'maximum' => '10']], true],
            'inverted' => [[['minimum' => '10', 'maximum' => '2']], false],
            'inverted by one' => [[['minimum' => '11', 'maximum' => '10']], false],
            'inverted in a later row' => [
                [
                    ['minimum' => '10', 'maximum' => '1000'],
                    ['minimum' => '1000', 'maximum' => '10'],
                ],
                false,
            ],
        ];
    }

    /**
     * @dataProvider for_rewards_amounts
     * @param array<int, array<string, string>> $rows
     */
    public function test_rewards_amounts_order(array $rows, bool $saved): void
    {
        $previous = ['settings' => [['pool_id' => 'pool1old', 'minimum' => '1', 'maximum' => '2']]];
        $submitted = [
            'settings' => array_map(
                static fn(array $amounts): array => ['pool_id' => 'pool1new'] + $amounts,
                $rows
            ),
        ];

        (new Admin(new NullLogger()))->setupHooks();
        update_option(Admin::OPTION_KEY, $previous);
        update_option(Admin::OPTION_KEY, $submitted);

        $this->assertSame($saved ? $submitted : $previous, get_option(Admin::OPTION_KEY));
        $this->assertCount($saved ? 0 : 1, get_settings_errors(Admin::OPTION_KEY));
    }
}
