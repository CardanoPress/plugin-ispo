<?php

/**
 * @package ThemePlate
 * @since   0.1.0
 */

namespace PBWebDev\CardanoPress\ISPO;

use CardanoPress\Dependencies\ThemePlate\Meta\PostMeta;
use CardanoPress\Foundation\AbstractAdmin;

class Admin extends AbstractAdmin
{
    public const OPTION_KEY = 'cp-ispo';

    protected function initialize(): void
    {
    }

    public function setupHooks(): void
    {
        add_action('init', function () {
            $this->settingsPage('CardanoPress - ISPO', [
                'parent' => Application::getInstance()->isReady() ? 'cardanopress' : '',
                'menu_title' => 'ISPO Settings',
            ]);
            $this->poolSettings();
            $this->exportSettings();
            $this->dashboardSettings();
        });

        add_action('themeplate_settings_cp-ispo_advanced', [$this, 'customStyle']);
        // After the settings library's own sanitizer at the default priority.
        add_filter('sanitize_option_' . self::OPTION_KEY, [$this, 'checkRewardsSettings'], 11);
    }

    /**
     * Keep the saved settings when a pool would conclude before it commences, or its maximum is below its minimum.
     *
     * @param mixed $value
     * @return mixed
     */
    public function checkRewardsSettings($value)
    {
        foreach ((array) ($value['settings'] ?? []) as $setting) {
            $message = $this->rewardsSettingsError((array) $setting);

            if ('' === $message) {
                continue;
            }

            // Only the admin screens load the settings errors API, not REST or cron.
            if (function_exists('add_settings_error')) {
                add_settings_error(self::OPTION_KEY, 'rewards-settings', $message);
            }

            return get_option(self::OPTION_KEY);
        }

        return $value;
    }

    /** @param array<string, mixed> $setting */
    protected function rewardsSettingsError(array $setting): string
    {
        $commence = $setting['commence'] ?? '';
        $conclude = $setting['conclude'] ?? '';

        if (is_numeric($commence) && is_numeric($conclude) && (int) $commence > (int) $conclude) {
            return __('Settings not saved: Conclude at Epoch is before Commence at Epoch.', 'cardanopress-ispo');
        }

        // Compare what the calculator will read, so a missing value counts as its default.
        $setting = Manager::withRewardsDefaults($setting);

        if ((float) $setting['minimum'] > (float) $setting['maximum']) {
            return __('Settings not saved: Maximum ADA is below Minimum ADA.', 'cardanopress-ispo');
        }

        return '';
    }

    /** @return array<string, array<string, mixed>> */
    protected function generalFields(): array
    {
        return [
            'allocated_tokens' => [
                'title' => __('Allocated Tokens', 'cardanopress-ispo'),
                'type' => 'number',
                'default' => '',
            ],
        ];
    }

    /** @return array<string, array<string, mixed>> */
    protected function delegationFields(): array
    {
        return [
            'pool_id' => [
                'title' => __('Bech32 ID', 'cardanopress-ispo'),
                'type' => 'text',
            ],
        ];
    }

    /** @return array<string, array<string, mixed>> */
    protected function rewardsFields(): array
    {
        return [
            'ration' => [
                'title' => __('Ratio Per ADA', 'cardanopress-ispo'),
                'description' => __('In percentage', 'cardanopress-ispo'),
                'type' => 'number',
                'default' => Manager::REWARDS_DEFAULTS['ration'],
                'required' => true,
                'options' => [
                    'min' => 0.001,
                    'max' => 100,
                    'step' => 0.001,
                ],
            ],
            'minimum' => [
                'title' => __('Minimum ADA', 'cardanopress-ispo'),
                'type' => 'number',
                'default' => Manager::REWARDS_DEFAULTS['minimum'],
                'required' => true,
                'options' => [
                    'min' => 1,
                    'step' => 1,
                ],
            ],
            'maximum' => [
                'title' => __('Maximum ADA', 'cardanopress-ispo'),
                'type' => 'number',
                'default' => Manager::REWARDS_DEFAULTS['maximum'],
                'required' => true,
                'options' => [
                    'min' => 2,
                    'step' => 1,
                ],
            ],
            'commence' => [
                'title' => __('Commence at Epoch', 'cardanopress-ispo'),
                'type' => 'number',
                'default' => 1,
                'options' => [
                    'min' => 1,
                    'step' => 1,
                ],
            ],
            'conclude' => [
                'title' => __('Conclude at Epoch', 'cardanopress-ispo'),
                'type' => 'number',
                'default' => 2,
                'options' => [
                    'min' => 2,
                    'step' => 1,
                ],
            ],
            'multiplier' => [
                'title' => __('Loyalty multiplier', 'cardanopress-ispo'),
                'description' => __('Every qualifying epoch', 'cardanopress-ispo'),
                'type' => 'number',
                'default' => Manager::REWARDS_DEFAULTS['multiplier'],
                'required' => true,
                'options' => [
                    'min' => 1,
                    'step' => 0.001,
                ],
            ],
        ];
    }

    public function poolSettings(): void
    {
        $fields = $this->delegationFields() + [
            'network' => [
                'type' => 'hidden',
                'default' => Manager::DEFAULT_NETWORK,
            ],
        ] + $this->generalFields() + $this->rewardsFields();
        $defaults = array_map(function ($field) {
            return $field['default'] ?? '';
        }, $fields);

        // A cleared rewards date is saved without its key, and the form would show the field default in its place.
        // The group default still fills a never-saved site and every new row.
        unset($fields['commence']['default'], $fields['conclude']['default']);

        $this->optionFields(__('Pool Settings', 'cardanopress-ispo'), [
            'data_prefix' => '',
            'fields' => [
                'settings' => [
                    'type' => 'group',
                    'style' => 'ispo-pool-settings',
                    'repeatable' => true,
                    'fields' => $fields,
                    'default' => $defaults,
                ],
            ],
        ]);
    }

    public function exportSettings(): void
    {
        $settings = array_filter(Manager::getSettings(), function ($setting) {
            return ! empty($setting['pool_id']);
        });
        $fields = array_combine(
            array_column($settings, 'pool_id'),
            array_map(function ($setting) {
                return [
                    'title' => $setting['pool_id'],
                    'type' => 'html',
                    'default' => Exporter::actionButton($setting['network'], $setting['pool_id']),
                ];
            }, $settings)
        );

        $this->optionFields(__('Export Data', 'cardanopress-ispo'), [
            'data_prefix' => 'export_',
            'context' => 'side',
            'fields' => $fields,
        ]);
    }

    public function dashboardSettings(): void
    {
        $poolIds = array_filter(Manager::getPoolIDs());
        $postMeta = new PostMeta(__('ISPO Settings', 'cardanopress-ispo'), [
            'data_prefix' => self::OPTION_KEY . '_',
            'show_on' => [
                'key' => 'template',
                'value' => 'Dashboard.php',
            ]
        ]);

        $postMeta->fields([
            'pool_id' => [
                'title' => __('Showcase Pool', 'cardanopress-ispo'),
                'type' => 'select',
                'options' => array_combine($poolIds, $poolIds),
            ],
        ]);
        $postMeta->location('page');
        $postMeta->create();

        $this->storeConfig($postMeta->get_config());
    }

    public function customStyle(): void
    {
        ob_start(); ?>

        <style>
            #themeplate_export-data .field-label {
                word-break: break-all;
            }
        </style>

        <?php
        echo wp_kses((string) ob_get_clean(), ['style' => []]);
    }
}
