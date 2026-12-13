<?php

/**
 * @package ThemePlate
 */

namespace Tests\Integration;

use PBWebDev\CardanoPress\ISPO\Admin;
use PBWebDev\CardanoPress\ISPO\Application;
use PBWebDev\CardanoPress\ISPO\Component;
use Tests\LoadDependencies;

class ComponentDatesTest extends \WP_UnitTestCase
{
    use LoadDependencies;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadDependencies();

        if (! defined('CARDANOPRESS_FILE')) {
            define('CARDANOPRESS_FILE', dirname(__DIR__, 2) . '/cardanopress-ispo.php');
        }

        new Application(CARDANOPRESS_FILE);

        update_option('date_format', 'F j, Y');
        update_option('time_format', 'g:i a');
    }

    /** @return array<string, array{0: mixed, 1: mixed, 2: string, 3: string}> */
    public static function for_epoch_dates(): array
    {
        return [
            'configured' => [400, 410, 'March 16, 2023 9:44 pm', 'May 10, 2023 9:44 pm'],
            'one epoch' => [400, 400, 'March 16, 2023 9:44 pm', 'March 21, 2023 9:44 pm'],
            'unconfigured' => ['', '', '', ''],
        ];
    }

    /**
     * @dataProvider for_epoch_dates
     * @param mixed $commence
     * @param mixed $conclude
     */
    public function test_epoch_dates(
        $commence,
        $conclude,
        string $expectedCommence,
        string $expectedConclude
    ): void {
        update_option(Admin::OPTION_KEY, [
            'settings' => [
                ['pool_id' => 'pool1test', 'commence' => $commence, 'conclude' => $conclude],
            ],
        ]);

        $component = new Component(false);

        $this->assertSame($expectedCommence, $component->commenceUTC());
        $this->assertSame($expectedConclude, $component->concludeUTC());
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function for_delegate_before(): array
    {
        // The settings page saves a cleared epoch without its key; a row migrated from before 1.3.0 may hold null.
        return [
            'configured' => [['commence' => 400, 'conclude' => 410], 'April 30, 2023 9:44 pm'],
            'one epoch' => [['commence' => 400, 'conclude' => 400], 'March 11, 2023 9:44 pm'],
            'unconfigured' => [['commence' => '', 'conclude' => ''], ''],
            'commence only' => [['commence' => 400], ''],
            'conclude only' => [['conclude' => 410], ''],
            'migrated null commence' => [['commence' => null, 'conclude' => 410], ''],
            'concludes before it commences' => [['commence' => 410, 'conclude' => 400], ''],
        ];
    }

    /**
     * @dataProvider for_delegate_before
     * @param array<string, mixed> $dates
     */
    public function test_delegate_before_is_the_start_of_the_epoch_before_the_conclude_epoch(
        array $dates,
        string $expected
    ): void {
        update_option(Admin::OPTION_KEY, ['settings' => [['pool_id' => 'pool1test'] + $dates]]);

        $this->assertSame($expected, (new Component(false))->delegateBeforeUTC());
    }
}
