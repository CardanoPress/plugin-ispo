<?php

/**
 * @package ThemePlate
 */

namespace Tests\Integration;

use CardanoPress\Dependencies\Psr\Log\NullLogger;
use PBWebDev\CardanoPress\ISPO\Admin;
use Tests\LoadDependencies;

class RewardsDatesOrderTest extends \WP_UnitTestCase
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
    public static function for_rewards_dates(): array
    {
        return [
            'in order' => [[['commence' => '450', 'conclude' => '460']], true],
            'equal' => [[['commence' => '450', 'conclude' => '450']], true],
            'commence only' => [[['commence' => '450']], true],
            'conclude only' => [[['conclude' => '460']], true],
            'inverted' => [[['commence' => '460', 'conclude' => '450']], false],
            'inverted in a later row' => [
                [
                    ['commence' => '450', 'conclude' => '460'],
                    ['commence' => '460', 'conclude' => '450'],
                ],
                false,
            ],
        ];
    }

    /**
     * @dataProvider for_rewards_dates
     * @param array<int, array<string, string>> $rows
     */
    public function test_rewards_dates_order(array $rows, bool $saved): void
    {
        $previous = ['settings' => [['pool_id' => 'pool1old', 'commence' => '1', 'conclude' => '2']]];
        $submitted = [
            'settings' => array_map(
                static fn(array $dates): array => ['pool_id' => 'pool1new'] + $dates,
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
