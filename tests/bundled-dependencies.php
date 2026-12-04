<?php // phpcs:ignore PSR1.Files.SideEffects.FoundWithSymbols

/**
 * Loads only the shipped dependencies, the way the plugin does, and prints OK when they work on their own.
 *
 * Run in a fresh PHP process by BundledDependenciesTest; WordPress is replaced by the few stubs the
 * Jetpack autoloader calls while loading.
 *
 * @package ThemePlate
 */

use CardanoPress\Clients\BlockfrostClient;
use CardanoPress\Dependencies\GuzzleHttp\Handler\MockHandler;
use CardanoPress\Dependencies\GuzzleHttp\HandlerStack;
use CardanoPress\Dependencies\GuzzleHttp\Middleware;
use CardanoPress\Dependencies\GuzzleHttp\Psr7\Response;

$root = dirname(__DIR__);

define('WP_PLUGIN_DIR', dirname($root));
define('WPMU_PLUGIN_DIR', WP_PLUGIN_DIR . '/mu-plugins');

function wp_normalize_path(string $path): string
{
    return str_replace('\\', '/', $path);
}

function trailingslashit(string $value): string
{
    return rtrim($value, '/\\') . '/';
}

/** @param mixed ...$args */
function add_action(...$args): bool
{
    return true;
}

/** @param mixed ...$args */
function add_filter(...$args): bool
{
    return true;
}

function did_action(string $hook): int
{
    return 1;
}

/**
 * @param mixed $fallback
 * @return mixed
 */
function get_option(string $option, $fallback = false)
{
    return [];
}

/** @return mixed */
function get_transient(string $transient)
{
    return false;
}

/** @param mixed $value */
function set_transient(string $transient, $value, int $expiration = 0): bool
{
    return true;
}

function is_multisite(): bool
{
    return false;
}

require $root . '/dependencies/vendor/autoload_packages.php';

$failures = [];
$expectedFramework = 'v2.19.0';
$lock = json_decode((string) file_get_contents($root . '/dependencies/composer.lock'), true);
$lockedFramework = '';

foreach ($lock['packages'] ?? [] as $package) {
    if ('cardanopress/framework' === $package['name']) {
        $lockedFramework = $package['version'];
    }
}

if ($expectedFramework !== $lockedFramework) {
    $failures[] = 'The shipped lock has framework ' . $lockedFramework . ', not ' . $expectedFramework;
}

$history = [];
$stack = new HandlerStack(new MockHandler([
    new Response(429),
    new Response(200, [], '{"ok":true}'),
]));
$stack->push(Middleware::history($history));

$response = (new BlockfrostClient('preprodtester', $stack))->request('GET', 'health');

if (2 !== count($history)) {
    $failures[] = 'The mock received ' . count($history) . ' requests, not 2';
}

if (200 !== $response['status_code'] || ['ok' => true] !== $response['data']) {
    $failures[] = 'A 429 without Retry-After was not retried: ' . json_encode($response);
}

$bundled = [
    BlockfrostClient::class => $root . '/dependencies/vendor/cardanopress/framework/',
    'PBWebDev\CardanoPress\ISPO\InputHelper' => $root . '/src/',
    'CardanoPress\ISPO\Dependencies\League\Csv\Writer' => $root . '/dependencies/League/',
];

foreach ($bundled as $class => $directory) {
    if (! class_exists($class)) {
        $failures[] = $class . ' does not load from the bundle';
    } elseif (0 !== strpos((string) (new ReflectionClass($class))->getFileName(), $directory)) {
        $failures[] = $class . ' is not loaded from ' . $directory;
    }
}

foreach (get_included_files() as $file) {
    if (0 === strpos($file, $root . '/vendor/')) {
        $failures[] = 'Loaded from the development vendor: ' . $file;
    }
}

echo ([] === $failures ? 'OK' : implode(PHP_EOL, $failures)) . PHP_EOL;

exit([] === $failures ? 0 : 1);
