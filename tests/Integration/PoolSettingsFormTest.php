<?php

/**
 * @package ThemePlate
 */

namespace Tests\Integration;

use CardanoPress\Dependencies\Psr\Log\NullLogger;
use DOMDocument;
use DOMElement;
use DOMXPath;
use PBWebDev\CardanoPress\ISPO\Admin;
use PBWebDev\CardanoPress\ISPO\Application;
use Tests\LoadDependencies;

class PoolSettingsFormTest extends \WP_UnitTestCase
{
    use LoadDependencies;

    private const ROW = [
        'pool_id' => '',
        'network' => 'mainnet',
        'allocated_tokens' => '1000000',
        'ration' => '5',
        'minimum' => '10',
        'maximum' => '1000',
        'commence' => '450',
        'conclude' => '460',
        'multiplier' => '1.5',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadDependencies();

        if (! defined('CARDANOPRESS_FILE')) {
            define('CARDANOPRESS_FILE', dirname(__DIR__, 2) . '/cardanopress-ispo.php');
        }

        delete_option(Admin::OPTION_KEY);
    }

    /**
     * Submits the pool settings form: the option goes through the settings page's sanitize filter.
     *
     * @param array<int, array<string, string>> $rows
     */
    private function submit(array $rows): void
    {
        (new Admin(new NullLogger()))->poolSettings();
        update_option(Admin::OPTION_KEY, ['settings' => $rows]);
    }

    /**
     * The values the pool settings form shows for a row, as the next request renders it.
     *
     * @return array<string, string>
     */
    private function formRow(string $index = '0'): array
    {
        new class (CARDANOPRESS_FILE) extends Application {
            public function isReady(): bool
            {
                return true;
            }
        };

        remove_all_actions('init');
        Application::getInstance()->setupHooks();
        do_action('init');

        ob_start();
        do_action('themeplate_settings_' . Admin::OPTION_KEY . '_normal', Admin::OPTION_KEY);

        $document = new DOMDocument();
        $document->loadHTML('<?xml encoding="utf-8"?>' . ob_get_clean(), LIBXML_NOERROR);

        $prefix = Admin::OPTION_KEY . '[settings][' . $index . '][';
        $inputs = (new DOMXPath($document))->query('//input[starts-with(@name, "' . $prefix . '")]') ?: [];
        $values = [];

        foreach ($inputs as $input) {
            if ($input instanceof DOMElement) {
                $values[substr($input->getAttribute('name'), strlen($prefix), -1)] = $input->getAttribute('value');
            }
        }

        return $values;
    }

    /** @return array<string, string> */
    private function storedRow(): array
    {
        return get_option(Admin::OPTION_KEY)['settings'][0];
    }

    /** @return iterable<string, array{string}> */
    public function provideDates(): iterable
    {
        yield 'commence' => ['commence'];
        yield 'conclude' => ['conclude'];
    }

    /** @dataProvider provideDates */
    public function test_a_cleared_date_stays_blank_on_the_next_save(string $date): void
    {
        $this->submit([[$date => ''] + self::ROW]);

        $this->assertArrayNotHasKey($date, $this->storedRow());

        $form = $this->formRow();

        $this->assertSame('', $form[$date]);

        $this->submit([$form]);

        $this->assertArrayNotHasKey($date, $this->storedRow());
    }

    public function test_saved_dates_are_kept(): void
    {
        $this->submit([self::ROW]);

        $form = $this->formRow();

        $this->assertSame(['450', '460'], [$form['commence'], $form['conclude']]);
    }

    public function test_a_never_saved_form_shows_the_default_dates(): void
    {
        $form = $this->formRow();

        $this->assertSame(['1', '2'], [$form['commence'], $form['conclude']]);
    }

    public function test_a_new_row_starts_with_the_default_dates(): void
    {
        $this->submit([self::ROW]);

        $template = $this->formRow('i-x');

        $this->assertSame(['1', '2'], [$template['commence'], $template['conclude']]);
    }

    public function test_a_never_saved_form_and_a_new_row_start_on_mainnet(): void
    {
        $this->assertSame('mainnet', $this->formRow()['network']);

        $this->submit([['network' => 'testnet'] + self::ROW]);

        $this->assertSame('mainnet', $this->formRow('i-x')['network']);
    }

    public function test_a_testnet_pool_stays_on_testnet_through_a_save(): void
    {
        $this->submit([['network' => 'testnet'] + self::ROW]);

        $form = $this->formRow();

        $this->assertSame('testnet', $form['network']);

        $this->submit([$form]);

        $this->assertSame('testnet', $this->storedRow()['network']);
    }

    /** @return array<string, array{array<string, ?string>}> */
    public static function for_unsaved_networks(): array
    {
        // Neither the settings page nor the upgrade stores an empty network, so the form has none to show.
        return [
            'missing' => [[]],
            'null' => [['network' => null]],
        ];
    }

    /**
     * @dataProvider for_unsaved_networks
     * @param array<string, ?string> $network
     */
    public function test_a_pool_saved_without_a_network_is_on_mainnet_after_a_save(array $network): void
    {
        $row = self::ROW;
        unset($row['network']);
        remove_all_filters('sanitize_option_' . Admin::OPTION_KEY);
        update_option(Admin::OPTION_KEY, ['settings' => [$network + $row]]);

        $form = $this->formRow();

        $this->assertSame('mainnet', $form['network']);

        $this->submit([$form]);

        $this->assertSame('mainnet', $this->storedRow()['network']);
    }
}
