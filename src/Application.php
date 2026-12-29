<?php

/**
 * @package ThemePlate
 * @since   0.1.0
 */

namespace PBWebDev\CardanoPress\ISPO;

use CardanoPress\Foundation\AbstractApplication;
use CardanoPress\Interfaces\TemplatesInterface;
use CardanoPress\Traits\Configurable;
use CardanoPress\Traits\Enqueueable;
use CardanoPress\Traits\Instantiable;
use CardanoPress\Traits\Templatable;

/**
 * @phpstan-import-type DataStructure from PoolManager
 */
class Application extends AbstractApplication
{
    use Configurable;
    use Enqueueable;
    use Instantiable;
    use Templatable {
        template as private renderTemplate;
    }

    protected PoolManager $poolManager;
    protected Exporter $exporter;

    protected function initialize(): void
    {
        $this->setInstance($this);

        $path = plugin_dir_path($this->getPluginFile());
        $this->admin = new Admin($this->logger('admin'));
        $this->manifest = new Manifest($path . 'assets/dist', $this->getData('Version'));
        $this->templates = new Templates($path . 'templates');
        $this->poolManager = new PoolManager($this->logger('poolManager'));
        $this->exporter = new Exporter($this->logger('exporter'));
    }

    public function setupHooks(): void
    {
        $this->admin->setupHooks();
        $this->manifest->setupHooks();
        $this->templates->setupHooks();
        $this->exporter->setupHooks();

        add_action('cardanopress_loaded', [$this, 'init']);
    }

    public function init(): void
    {
        load_plugin_textdomain($this->getData('TextDomain'));

        (new Actions())->setupHooks();
        (new Shortcode())->setupHooks();
    }

    /** @param array<string, mixed> $variables */
    public function template(string $name, array $variables = []): void
    {
        if (isset($variables['list']) && $this->isExtraRewards($name)) {
            $variables['list'] = InputHelper::listNameOrItems($variables['list']);

            if ('' === $variables['list']) {
                return;
            }
        }

        $this->renderTemplate($name, $variables);
    }

    /** The loader also finds "./part//extra-rewards", and some servers ignore capitals in file names. */
    private function isExtraRewards(string $name): bool
    {
        $folders = array_diff(explode('/', strtolower($name)), ['', '.']);

        return 'part/extra-rewards' === implode('/', $folders);
    }

    public function getTemplates(): TemplatesInterface
    {
        return $this->templates;
    }

    public function isReady(): bool
    {
        $function = function_exists('cardanoPress');
        $namespace = 'PBWebDev\\CardanoPress\\';
        $admin = class_exists($namespace . 'Admin');
        $blockfrost = class_exists($namespace . 'Blockfrost');

        return $function && $admin && $blockfrost;
    }

    public function userProfile(): Profile
    {
        static $user;

        $current = wp_get_current_user();

        // Signing in or out replaces the current user object, so the cached profile follows it.
        if (null === $user || $user->getData() !== $current) {
            $user = new Profile($current);
        }

        return $user;
    }

    /** @return DataStructure */
    public function delegationPool(): array
    {
        static $data;

        if (null === $data) {
            $data = $this->poolManager->getData();
        }

        $saved = array_filter(Manager::getPoolIDs());
        // The cached details can still start with a removed pool, so a saved pool goes first.
        $showcase = $this->showcasePool($saved) ?: current($saved) ?: (string) array_key_first($data);

        // A failed or skipped lookup leaves no pool details, but a saved pool is still the one to show.
        $poolId = in_array($showcase, $saved, true) ? $showcase : '';

        return array_merge(PoolManager::DATA_STRUCTURE, ['pool_id' => $poolId], $data[$showcase] ?? []);
    }

    /**
     * The page's Showcase Pool, or the first saved pool once that one is no longer saved.
     * Empty for a page that never chose one, and still the removed one while no pool is saved.
     *
     * @param string[] $saved
     */
    private function showcasePool(array $saved): string
    {
        $showcase = get_post_meta((int) get_the_ID(), Admin::OPTION_KEY . '_pool_id', true);
        $showcase = is_string($showcase) ? $showcase : '';

        if ('' === $showcase || in_array($showcase, $saved, true)) {
            return $showcase;
        }

        return current($saved) ?: $showcase;
    }

    /**
     * The details of the saved pool that a page shows under this Pool ID, or null when no saved pool matches.
     *
     * @return ?DataStructure
     */
    public function savedPool(string $poolId): ?array
    {
        if ('' === $poolId) {
            return null;
        }

        $data = $this->poolManager->getData();

        foreach (array_filter(Manager::getPoolIDs()) as $saved) {
            $details = array_merge(PoolManager::DATA_STRUCTURE, ['pool_id' => $saved], $data[$saved] ?? []);

            // A page shows a pool saved by its hex ID under that ID until the details with its Bech32 ID are cached.
            if ($poolId === $saved || $poolId === $details['pool_id']) {
                return $details;
            }
        }

        return null;
    }

    /** @return mixed */
    public function option(string $key)
    {
        $map = [
            'allocated_tokens' => 'allocated_tokens',
            'delegation_pool_id' => 'pool_id',
            'rewards_ration' => 'ration',
            'rewards_minimum' => 'minimum',
            'rewards_maximum' => 'maximum',
            'rewards_commence' => 'commence',
            'rewards_conclude' => 'conclude',
            'rewards_multiplier' => 'multiplier',
        ];

        if (in_array($key, array_keys($map), true)) {
            $settings = $this->admin->getOption('settings');
            $saved = array_filter(Manager::getPoolIDs());
            $showcase = array_search($this->showcasePool($saved), $saved, true);

            if (false === $showcase) {
                $showcase = 0;
            }

            $setting = $settings[$showcase] ?? [];

            if ([] !== $setting) {
                $setting = Manager::withRewardsDefaults($setting);
            }

            return $setting[$map[$key]] ?? '';
        }

        return $this->admin->getOption($key);
    }

    public function isUserDelegated(): bool
    {
        if (
            !function_exists('cardanoPress') ||
            // @phpstan-ignore function.alreadyNarrowedType
            !method_exists(cardanoPress(), 'userProfile') ||
            // @phpstan-ignore function.alreadyNarrowedType
            !method_exists(cardanoPress()->userProfile(), 'getAccountInfo')
        ) {
            return false;
        }

        $account = cardanoPress()->userProfile()->getAccountInfo();

        if (! ($account['active'] ?? false)) {
            return false;
        }

        $delegation = $this->delegationPool();

        if (empty($delegation['pool_id'])) {
            return false;
        }

        return $account['pool_id'] === $delegation['pool_id'];
    }

    public function component(bool $echo = true): Component
    {
        return new Component($echo);
    }
}
