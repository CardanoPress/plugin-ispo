<?php // phpcs:ignore PSR1.Files.SideEffects.FoundWithSymbols

/**
 * Plugin Name: CardanoPress - ISPO
 * Plugin URI:  https://github.com/CardanoPress/plugin-ispo
 * Author:      CardanoPress
 * Author URI:  https://cardanopress.io
 * Description: A CardanoPress extension for ISPO
 * Version:     2.0.1
 * License:     GPL-2.0-only
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * Text Domain: cardanopress-ispo
 *
 * Requires at least: 5.9
 * Requires PHP:      8.2
 *
 * Requires Plugins: cardanopress
 *
 * @package ThemePlate
 * @since   0.1.0
 */

// Accessed directly
if (! defined('ABSPATH')) {
    exit;
}

/* ==================================================
Global constants
================================================== */

if (! defined('CP_ISPO_FILE')) {
    define('CP_ISPO_FILE', __FILE__);
}

/*
 * The bundled framework needs PHP 8.2. Below it nothing else loads: a function declared at the top level
 * of this file would exist even after an early return.
 */
// @phpstan-ignore if.alwaysFalse (PHPStan analyses for PHP 8.2 and up, the versions this check lets through)
if (version_compare(PHP_VERSION, '8.2', '<')) {
    function cpISPORequiresPhp(): void
    {
        if (! current_user_can(is_network_admin() ? 'manage_network_plugins' : 'activate_plugins')) {
            return;
        }

        printf(
            '<div class="notice notice-error"><p>%s</p></div>',
            esc_html(
                sprintf(
                    /* translators: 1: required PHP, 2: current PHP, 3: last version for older PHP, 4: its address */
                    __('CardanoPress - ISPO 2.0 needs PHP %1$s or higher, and this site runs PHP %2$s. ISPO stays inactive until you update PHP. On PHP 7.4, you can install ISPO %3$s from %4$s', 'cardanopress-ispo'), // phpcs:ignore Generic.Files.LineLength.TooLong
                    '8.2',
                    PHP_VERSION,
                    '1.11.8',
                    'https://github.com/CardanoPress/plugin-ispo/releases'
                )
            )
        );
    }

    add_action('admin_notices', 'cpISPORequiresPhp');
    add_action('network_admin_notices', 'cpISPORequiresPhp');

    return;
}

require_once __DIR__ . '/bootstrap.php';
