<?php

/**
 * @package ThemePlate
 */

namespace Tests\Integration;

use PBWebDev\CardanoPress\ISPO\Actions;
use PBWebDev\CardanoPress\ISPO\Application;
use PBWebDev\CardanoPress\ISPO\Manifest;
use Tests\LoadDependencies;

class ActionsTest extends \WP_UnitTestCase
{
    use LoadDependencies;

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

        add_filter('wp_doing_ajax', '__return_true');
        add_filter('wp_die_ajax_handler', [$this, 'get_wp_die_handler']);
    }

    protected function tearDown(): void
    {
        remove_filter('wp_doing_ajax', '__return_true');
        remove_filter('wp_die_ajax_handler', [$this, 'get_wp_die_handler']);
        $_POST = [];
        $_REQUEST = [];

        parent::tearDown();
    }

    public function test_getStakeRewards_rejects_array_input(): void
    {
        $_POST['stakeAddress'] = ['injected'];
        $_POST['_wpnonce'] = wp_create_nonce('cardanopress-actions');
        $_REQUEST['_wpnonce'] = $_POST['_wpnonce'];

        $this->expectException(\WPDieException::class);

        $actions = new Actions();
        $actions->getStakeRewards();
    }

    public function test_localized_messages_include_the_unrecorded_delegation_message(): void
    {
        $handle = Manifest::HANDLE_PREFIX . 'script';

        wp_register_script($handle, 'script.js', [], '1', true);
        (new Actions())->localizeMessages();

        $this->assertSame(
            'var cardanoPressISPOMessages = {"delegating":"Processing...","tracking":"Tracking...",'
            . '"unrecorded":"Your delegation was sent but not recorded. '
            . 'Do not delegate again; contact the site administrator."};',
            wp_scripts()->get_data($handle, 'data')
        );

        wp_deregister_script($handle);
    }

    /** @return array<string, array{0: mixed, 1: array<string, mixed>}> */
    public static function for_stake_rewards(): array
    {
        return [
            'array input' => [
                ['injected'],
                ['success' => false, 'data' => 'Something is wrong. Please try again'],
            ],
            'empty input' => [
                '',
                ['success' => false, 'data' => 'Something is wrong. Please try again'],
            ],
            'not an address' => [
                'injected',
                ['success' => false, 'data' => 'Invalid address format provided.'],
            ],
            'connected stake address' => [
                'stake_test1uqconnected',
                [
                    'success' => true,
                    'data' => [
                        'amount' => 12.5,
                        'extra' => null,
                        'message' => 'Successfully tracked rewards.',
                    ],
                ],
            ],
        ];
    }

    /**
     * @dataProvider for_stake_rewards
     * @param mixed $input
     * @param array<string, mixed> $expected
     */
    public function test_getStakeRewards_responds_to_the_posted_address($input, array $expected): void
    {
        $userId = self::factory()->user->create();

        if ($userId instanceof \WP_Error) {
            $this->fail($userId->get_error_message());
        }

        update_user_meta($userId, 'cardanopress_connected_stake', 'stake_test1uqconnected');
        update_user_meta($userId, 'cp_ispo_calculated_rewards', 12.5);
        wp_set_current_user($userId);

        $_POST['stakeAddress'] = $input;
        $_POST['_wpnonce'] = wp_create_nonce('cardanopress-actions');
        $_REQUEST['_wpnonce'] = $_POST['_wpnonce'];

        ob_start();

        try {
            (new Actions())->getStakeRewards();
        } catch (\WPDieException $exception) {
            // wp_send_json_*() ends the request with wp_die(), which throws under the test handler.
        }

        $this->assertSame($expected, json_decode((string) ob_get_clean(), true));
    }
}
