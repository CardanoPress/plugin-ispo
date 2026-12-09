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
use PBWebDev\CardanoPress\ISPO\Installer;
use PBWebDev\CardanoPress\ISPO\Manager;
use Tests\LoadDependencies;

class EmptyPoolIdTest extends \WP_UnitTestCase
{
    use LoadDependencies;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadDependencies();

        if (! defined('CARDANOPRESS_FILE')) {
            define('CARDANOPRESS_FILE', dirname(__DIR__, 2) . '/cardanopress-ispo.php');
        }
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['wp_meta_boxes']);

        parent::tearDown();
    }

    /**
     * A pool row as the settings page stores it: ThemePlate drops empty values, so an empty Bech32 ID leaves no key.
     *
     * @return array<string, string>
     */
    private function row(?string $poolId = null): array
    {
        $row = [
            'network' => 'mainnet',
            'ration' => '1',
            'minimum' => '1',
            'maximum' => '2',
            'commence' => '1',
            'conclude' => '2',
            'multiplier' => '1',
        ];

        return null === $poolId ? $row : ['pool_id' => $poolId] + $row;
    }

    /** @param array<int, array<string, string>> $rows */
    private function storeRows(array $rows): void
    {
        update_option(Admin::OPTION_KEY, ['settings' => $rows]);
    }

    /**
     * Boots the Application after the option is saved, since it keeps the option it first reads.
     */
    private function bootAndRunInit(): void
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
    }

    /** @return string[] */
    private function exportDataPools(): array
    {
        ob_start();
        do_action('themeplate_settings_' . Admin::OPTION_KEY . '_side');

        $labels = $this->query((string) ob_get_clean(), '//*[@id="themeplate_export-data"]//label');

        return array_map(static function (DOMElement $label): string {
            return $label->textContent;
        }, $labels);
    }

    /** @return string[] */
    private function showcaseOptions(): array
    {
        require_once ABSPATH . 'wp-admin/includes/template.php';

        $page = self::factory()->post->create_and_get([
            'post_type' => 'page',
            'meta_input' => ['_wp_page_template' => 'Dashboard.php'],
        ]);

        set_current_screen('page');
        do_action('add_meta_boxes_page', $page);

        $box = $GLOBALS['wp_meta_boxes']['page']['normal']['default']['themeplate_ispo-settings'];

        ob_start();
        call_user_func($box['callback'], $page);

        $options = $this->query((string) ob_get_clean(), '//select/option[not(@disabled)]');

        return array_map(static function (DOMElement $option): string {
            return $option->getAttribute('value');
        }, $options);
    }

    /** @return DOMElement[] */
    private function query(string $html, string $expression): array
    {
        $document = new DOMDocument();

        $document->loadHTML('<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR);

        $elements = [];

        foreach ((new DOMXPath($document))->query($expression) ?: [] as $node) {
            if ($node instanceof DOMElement) {
                $elements[] = $node;
            }
        }

        return $elements;
    }

    private function applicationNotReadyNotice(): string
    {
        ob_start();
        (new Installer(Application::getInstance()))->noticeApplicationNotReady();

        return (string) ob_get_clean();
    }

    public function test_requests_load_with_a_stored_row_without_a_pool_id(): void
    {
        $this->storeRows([$this->row()]);
        $this->bootAndRunInit();

        $this->assertSame([], $this->exportDataPools());
    }

    public function test_requests_load_after_saving_an_empty_pool_id_through_the_settings_page(): void
    {
        (new Admin(new NullLogger()))->poolSettings();
        $this->storeRows([$this->row('')]);

        $this->assertArrayNotHasKey('pool_id', get_option(Admin::OPTION_KEY)['settings'][0]);

        $this->bootAndRunInit();

        $this->assertSame([], $this->exportDataPools());
    }

    public function test_requests_load_on_a_fresh_install(): void
    {
        delete_option(Admin::OPTION_KEY);
        $this->bootAndRunInit();

        $this->assertSame([], $this->exportDataPools());
        $this->assertSame([], $this->showcaseOptions());
    }

    public function test_requests_load_with_an_empty_pool_list(): void
    {
        update_option(Admin::OPTION_KEY, ['settings' => []]);
        $this->bootAndRunInit();

        $this->assertSame([], $this->exportDataPools());
    }

    public function test_pool_id_lookup_returns_that_pools_own_row(): void
    {
        $this->storeRows([$this->row(), $this->row('pool1valid')]);
        $this->bootAndRunInit();

        $index = array_search('pool1valid', Manager::getPoolIDs(), true);

        $this->assertSame('pool1valid', Manager::getSettings((int) $index)['pool_id']);
    }

    public function test_export_data_lists_only_pools_with_an_id(): void
    {
        $this->storeRows([$this->row(), $this->row('pool1valid')]);
        $this->bootAndRunInit();

        $this->assertSame(['pool1valid'], $this->exportDataPools());
    }

    public function test_showcase_select_lists_only_pools_with_an_id(): void
    {
        $this->storeRows([$this->row(), $this->row('pool1valid')]);
        $this->bootAndRunInit();

        $this->assertSame(['pool1valid'], $this->showcaseOptions());
    }

    public function test_page_without_a_showcase_pool_reads_the_first_row(): void
    {
        $this->storeRows([$this->row('pool1valid'), $this->row()]);
        $this->bootAndRunInit();

        $pageId = self::factory()->post->create(['post_type' => 'page']);

        if ($pageId instanceof \WP_Error) {
            $this->fail($pageId->get_error_message());
        }

        $GLOBALS['post'] = get_post($pageId);

        $this->assertSame('', get_post_meta($pageId, Admin::OPTION_KEY . '_pool_id', true));
        $this->assertSame('pool1valid', Application::getInstance()->option('delegation_pool_id'));
    }

    /** @return array<string, array{0: array<string, mixed>|null}> */
    public function provideSettingsWithoutAPoolId(): array
    {
        return [
            'option deleted' => [null],
            'row without a pool_id key' => [['settings' => [$this->row()]]],
            'row with an empty pool_id' => [['settings' => [$this->row('')]]],
        ];
    }

    /**
     * @dataProvider provideSettingsWithoutAPoolId
     * @param array<string, mixed>|null $option
     */
    public function test_notice_asks_for_a_pool_id_when_no_row_has_one(?array $option): void
    {
        if (null === $option) {
            delete_option(Admin::OPTION_KEY);
        } else {
            update_option(Admin::OPTION_KEY, $option);
        }

        $this->bootAndRunInit();

        $this->assertStringContainsString('requires a delegation pool ID', $this->applicationNotReadyNotice());
    }

    public function test_notice_is_silent_when_a_row_has_a_pool_id(): void
    {
        $this->storeRows([$this->row(), $this->row('pool1valid')]);
        $this->bootAndRunInit();

        $this->assertSame('', $this->applicationNotReadyNotice());
    }
}
