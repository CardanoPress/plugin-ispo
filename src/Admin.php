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
                'default' => 1,
                'options' => [
                    'min' => 0.001,
                    'max' => 100,
                    'step' => 0.001,
                ],
            ],
            'minimum' => [
                'title' => __('Minimum ADA', 'cardanopress-ispo'),
                'type' => 'number',
                'default' => 1,
                'options' => [
                    'min' => 1,
                    'step' => 1,
                ],
            ],
            'maximum' => [
                'title' => __('Maximum ADA', 'cardanopress-ispo'),
                'type' => 'number',
                'default' => 2,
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
                'default' => 1,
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
                'default'  => 'mainnet',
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
