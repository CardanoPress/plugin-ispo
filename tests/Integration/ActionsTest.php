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

    /** @return array<string, array{0: mixed, 1: array<string, mixed>}> */
    public static function for_delegation_data(): array
    {
        $unconfirmed = [
            'success' => false,
            'data' => 'This pool could not be confirmed. Reload the page and try again.',
        ];
        $unavailable = [
            'success' => false,
            'data' => 'The details of this pool are not available yet. Please try again in a few minutes.',
        ];

        return [
            'first saved pool' => ['pool1first', ['success' => true, 'data' => 'hexfirst']],
            'second saved pool' => ['pool1second', ['success' => true, 'data' => 'hexsecond']],
            'pool saved by its hex ID' => ['pool1third', ['success' => true, 'data' => 'hexthird']],
            'hex ID that the pool is saved by' => ['hexthird', ['success' => true, 'data' => 'hexthird']],
            'saved pool without cached details' => ['pool1fresh', $unavailable],
            'cached pool that is not saved' => ['pool1gone', $unconfirmed],
            'unknown ID' => ['pool1other', $unconfirmed],
            'blank ID' => ['', $unconfirmed],
            'no ID' => [null, $unconfirmed],
            'list' => [['pool1second'], $unconfirmed],
        ];
    }

    /**
     * @dataProvider for_delegation_data
     * @param mixed $input
     * @param array<string, mixed> $expected
     */
    public function test_getDelegationData_answers_for_the_posted_pool($input, array $expected): void
    {
        update_option('cp-ispo', ['settings' => [
            ['pool_id' => 'pool1first'],
            ['pool_id' => 'pool1second'],
            ['pool_id' => 'hexthird'],
            ['pool_id' => 'pool1fresh'],
            ['pool_id' => 'pool1unnamed'],
            ['network' => 'mainnet'],
        ]]);
        update_option('cp-ispo-pool-data', [
            'pool1gone' => ['pool_id' => 'pool1gone', 'hex' => 'hexgone'],
            'pool1first' => ['pool_id' => 'pool1first', 'hex' => 'hexfirst'],
            'pool1second' => ['pool_id' => 'pool1second', 'hex' => 'hexsecond'],
            'hexthird' => ['pool_id' => 'pool1third', 'hex' => 'hexthird'],
            'pool1unnamed' => ['pool_id' => '', 'hex' => 'hexunnamed'],
        ]);
        update_option('tcs_cp-ispo-pool-data', time() + HOUR_IN_SECONDS);

        if (null !== $input) {
            $_POST['poolId'] = $input;
        }

        $_POST['_wpnonce'] = wp_create_nonce('cardanopress-actions');
        $_REQUEST['_wpnonce'] = $_POST['_wpnonce'];

        ob_start();

        try {
            (new Actions())->getDelegationData();
        } catch (\WPDieException $exception) {
            // wp_send_json_*() ends the request with wp_die(), which throws under the test handler.
        }

        $this->assertSame($expected, json_decode((string) ob_get_clean(), true));
    }
}
