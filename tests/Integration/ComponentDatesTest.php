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
}
