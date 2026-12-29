<?php

/**
 * @package ThemePlate
 * @since   0.1.0
 */

namespace PBWebDev\CardanoPress\ISPO;

use CardanoPress\Helpers\NumberHelper;
use CardanoPress\Helpers\WalletHelper;
use CardanoPress\Interfaces\HookInterface;
use DateTimeZone;
use PBWebDev\CardanoPress\Blockfrost;
use WP_User;

class Actions implements HookInterface
{
    public function setupHooks(): void
    {
        add_action('cardanopress_wallet_status_checks', [$this, 'getAccountDetails']);
        add_action('wp_ajax_nopriv_cp-ispo_track_rewards', [$this, 'getStakeRewards']);
        add_action('wp_ajax_cp-ispo_track_rewards', [$this, 'getStakeRewards']);
        add_action('wp_ajax_cp-ispo_delegation_data', [$this, 'getDelegationData']);
        add_action('wp_enqueue_scripts', [$this, 'localizeMessages'], 20);
    }

    /** @return array<string, string> */
    protected static function customizableMessages(string $type): array
    {
        $data = [
            'script' => [
                'delegating' => __('Processing...', 'cardanopress-ispo'),
                'tracking' => __('Tracking...', 'cardanopress-ispo'),
                'unrecorded' => __(
                    'Your delegation was sent but not recorded. Do not delegate again; contact the site administrator.',
                    'cardanopress-ispo'
                ),
            ],
            'ajax' => [
                'somethingWrong' => __('Something is wrong. Please try again', 'cardanopress-ispo'),
                'unsupportedNetwork' => __('Unsupported network %s', 'cardanopress-ispo'),
                'unconfirmedPool' => __(
                    'This pool could not be confirmed. Reload the page and try again.',
                    'cardanopress-ispo'
                ),
                'unavailablePool' => __(
                    'The details of this pool are not available yet. Please try again in a few minutes.',
                    'cardanopress-ispo'
                ),
                'successfulTrack' => __('Successfully tracked rewards.', 'cardanopress-ispo'),
            ],
            'error' => [
                'invalidAddress' => __('Invalid address format provided.', 'cardanopress-ispo'),
            ],
        ];

        return $data[$type];
    }

    public static function getAjaxMessage(string $type): string
    {
        $messages = apply_filters('cp-ispo-ajax_messages', self::customizableMessages('ajax'));

        return $messages[$type] ?? '';
    }

    public static function getErrorMessage(string $type): string
    {
        $messages = apply_filters('cp-ispo-error_messages', self::customizableMessages('error'));

        return $messages[$type] ?? '';
    }

    public function localizeMessages(): void
    {
        $messages = apply_filters('cp-ispo-script_messages', $this->customizableMessages('script'));

        wp_localize_script(Manifest::HANDLE_PREFIX . 'script', 'cardanoPressISPOMessages', $messages);
    }

    public static function getCardanoscanLink(string $network, string $endpoint): string
    {
        return WalletHelper::getCardanoscanLink($network, $endpoint);
    }

    public static function toUnixTimestamp(string $epoch): int
    {
        return NumberHelper::toUnixTimestamp((int) $epoch);
    }

    public static function toUTC(string $epoch): string
    {
        $format = get_option('date_format') . ' ' . get_option('time_format');
        $format = apply_filters('cp-ispo-date_format', $format);

        return (string) wp_date($format, self::toUnixTimestamp($epoch), new DateTimeZone('UTC'));
    }

    public function getAccountDetails(WP_User $user): void
    {
        $userProfile = new Profile($user);
        $queryNetwork = $userProfile->connectedNetwork();

        if (! Blockfrost::isReady($queryNetwork)) {
            return;
        }

        $rewards = Manager::getRewards($userProfile->connectedStake(), $queryNetwork);

        $userProfile->saveCalculatedRewards($rewards);
    }

    protected function filterStakeAddress(string $inputAddress): string
    {
        $inputAddress = sanitize_text_field($inputAddress);

        if (0 === strpos($inputAddress, 'stake1') || 0 === strpos($inputAddress, 'stake_test1')) {
            return $inputAddress;
        }

        if (0 === strpos($inputAddress, 'addr1') || 0 === strpos($inputAddress, 'addr_test1')) {
            $queryNetwork = WalletHelper::getNetworkFromAddress($inputAddress);

            if (! Blockfrost::isReady($queryNetwork)) {
                wp_send_json_error(sprintf(self::getAjaxMessage('unsupportedNetwork'), $queryNetwork));
            }

            $blockfrost = new Blockfrost($queryNetwork);
            $addressDetails = $blockfrost->getAddressDetails($inputAddress);

            return $addressDetails['stake_address'] ?? '';
        }

        return '';
    }

    public function getStakeRewards(): void
    {
        check_ajax_referer('cardanopress-actions');

        $stakeAddress = InputHelper::sanitizePostString('stakeAddress');

        if (null === $stakeAddress || '' === $stakeAddress || ! Application::getInstance()->isReady()) {
            wp_send_json_error(self::getAjaxMessage('somethingWrong'));
        }

        $stakeAddress = $this->filterStakeAddress($stakeAddress);

        if ('' === $stakeAddress) {
            wp_send_json_error(self::getErrorMessage('invalidAddress'));
        }

        $currentUser = wp_get_current_user();

        if (0 !== $currentUser->ID) {
            $userProfile = new Profile($currentUser);

            if ($userProfile->connectedStake() === $stakeAddress) {
                wp_send_json_success([
                    'amount' => $userProfile->getCalculatedRewards(),
                    'extra' => apply_filters('cp-ispo-extra_tracked_rewards', null, $stakeAddress),
                    'message' => self::getAjaxMessage('successfulTrack'),
                ]);
            }
        }

        $queryNetwork = WalletHelper::getNetworkFromStake($stakeAddress);

        if (! Blockfrost::isReady($queryNetwork)) {
            wp_send_json_error(sprintf(self::getAjaxMessage('unsupportedNetwork'), $queryNetwork));
        }

        wp_send_json_success([
            'amount' => Manager::getRewards($stakeAddress, $queryNetwork),
            'extra' => apply_filters('cp-ispo-extra_tracked_rewards', null, $stakeAddress),
            'message' => self::getAjaxMessage('successfulTrack'),
        ]);
    }

    public function getDelegationData(): void
    {
        check_ajax_referer('cardanopress-actions');

        // This request has no page of its own, so the page sends the Pool ID it shows.
        $poolData = Application::getInstance()->savedPool((string) InputHelper::sanitizePostString('poolId'));

        if (null === $poolData) {
            wp_send_json_error(self::getAjaxMessage('unconfirmedPool'));
        }

        if (empty($poolData['hex'])) {
            wp_send_json_error(self::getAjaxMessage('unavailablePool'));
        }

        wp_send_json_success($poolData['hex']);
    }
}
