<?php

/**
 * @package ThemePlate
 */

namespace Tests\Integration;

class DashboardDatesTest extends \WP_UnitTestCase
{
    /** @return array<string, array{0: array<string, string>, 1: ?string, 2: ?string}> */
    public static function for_saved_dates(): array
    {
        return [
            'no dates' => [[], null, null],
            'empty dates' => [['commence' => '', 'conclude' => ''], null, null],
            'commence only' => [['commence' => '450'], 'Starts: November 21, 2023 9:44 pm UTC', null],
            'conclude only' => [['conclude' => '460'], 'Ends: January 15, 2024 9:44 pm UTC', null],
            'both dates' => [
                ['commence' => '450', 'conclude' => '460'],
                'Starts: November 21, 2023 9:44 pm UTC | Ends: January 15, 2024 9:44 pm UTC',
                'Delegate before: January 5, 2024 9:44 pm UTC',
            ],
            'one epoch' => [
                ['commence' => '450', 'conclude' => '450'],
                'Starts: November 21, 2023 9:44 pm UTC | Ends: November 26, 2023 9:44 pm UTC',
                'Delegate before: November 16, 2023 9:44 pm UTC',
            ],
        ];
    }

    /**
     * The Dashboard needs the core plugin, which defines cardanoPress() for good, so each case runs in its own process.
     *
     * @dataProvider for_saved_dates
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     * @param array<string, string> $dates
     */
    public function test_dashboard_shows_only_the_saved_dates(
        array $dates,
        ?string $expected,
        ?string $delegateBefore
    ): void {
        $root = dirname(__DIR__, 2);

        update_option('date_format', 'F j, Y');
        update_option('time_format', 'g:i a');
        update_option('cp-ispo', ['settings' => [['pool_id' => 'pool1test'] + $dates]]);
        update_option('cp-ispo-pool-data', ['pool1test' => ['pool_id' => 'pool1test']]);
        update_option('tcs_cp-ispo-pool-data', time() + HOUR_IN_SECONDS, false);

        require_once $root . '/dependencies/vendor/autoload_packages.php';
        require_once $root . '/.cache/cardanopress/dependencies/vendor/autoload_packages.php';
        require_once $root . '/.cache/cardanopress/cardanopress.php';
        require_once $root . '/cardanopress-ispo.php';

        ob_start();
        cpISPO()->template('page/Dashboard');
        $html = (string) ob_get_clean();

        preg_match('#<section id="banner">.*?</section>#s', $html, $banner);
        // Compare the text as a browser lays it out: whitespace runs collapse, none kept at a paragraph's edges.
        $banner = (string) preg_replace(['#\s+#', '#<p> #', '# </p>#'], [' ', '<p>', '</p>'], $banner[0] ?? '');

        $this->assertStringContainsString('Initial Stake Pool Offering', $banner);
        $this->assertStringNotContainsString(
            ' UTC',
            str_replace([(string) $expected, (string) $delegateBefore], '', $banner)
        );

        if (null === $expected) {
            $this->assertStringNotContainsString('Starts:', $banner);
            $this->assertStringNotContainsString('Ends:', $banner);
        } else {
            $this->assertStringContainsString('<p>' . $expected . '</p>', $banner);
        }

        if (null === $delegateBefore) {
            $this->assertStringNotContainsString('Delegate before:', $banner);
        } else {
            $this->assertStringContainsString('<p>' . $delegateBefore . '</p>', $banner);
        }
    }
}
