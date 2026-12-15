<?php // phpcs:ignore PSR1.Files.SideEffects.FoundWithSymbols

/**
 * Loads the plugin once cardanopress-ispo.php has checked the PHP version.
 *
 * @package ThemePlate
 * @since   2.0.0
 */

// Accessed directly
if (! defined('ABSPATH')) {
    exit;
}

use PBWebDev\CardanoPress\ISPO\Application;
use PBWebDev\CardanoPress\ISPO\Installer;

// Load the main plugin class
require_once plugin_dir_path(CP_ISPO_FILE) . 'dependencies/vendor/autoload_packages.php';

function cpISPO(): Application
{
    static $application;

    if (null === $application) {
        $application = new Application(CP_ISPO_FILE);
    }

    return $application;
}

// Instantiate
cpISPO()->setupHooks();
(new Installer(cpISPO()))->setupHooks();
