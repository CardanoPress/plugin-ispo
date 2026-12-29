<?php

/**
 * @package ThemePlate
 */

namespace Tests\Integration;

use CardanoPress\TemplateLoader;
use PBWebDev\CardanoPress\ISPO\Application;
use PBWebDev\CardanoPress\ISPO\Shortcode;
use Tests\LoadDependencies;

class ExtraRewardsTest extends \WP_UnitTestCase
{
    use LoadDependencies;

    private const TEMPLATE = 'part/extra-rewards';

    /** How the template printed the list up to 2.0.0. */
    private const OLD_COPY = '<?php $list ??= "extraRewards"; ?>'
        . '<template x-if="<?php echo esc_js($list); ?>">'
        . '<template x-for="reward in <?php echo esc_js($list); ?>"></template></template>';

    private ?string $theme = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadDependencies();

        if (! defined('CARDANOPRESS_FILE')) {
            define('CARDANOPRESS_FILE', dirname(__DIR__, 2) . '/cardanopress-ispo.php');
        }

        new Application(CARDANOPRESS_FILE);
        (new Shortcode())->setupHooks();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        if (null !== $this->theme) {
            $this->rmdir($this->theme);
            $this->delete_folders($this->theme);
            wp_set_template_globals();
        }
    }

    /** @return array<string, array{string, string}> variables of the shortcode => list on the page */
    public static function for_list(): array
    {
        return [
            'no variables' => ['', 'extraRewards'],
            'no list' => ['text=Go', 'extraRewards'],
            'name' => ['list=myRewards', 'myRewards'],
            'JSON array' => ['list=%5B%22A%22,%22B%22%5D', '["A","B"]'],
            'JSON object' => ['list=%7B%22first%22:%22A%22%7D', '{"first":"A"}'],
            'array' => ['list%5B%5D=A&amp;list%5B%5D=B', '["A","B"]'],
            'name after another variable' => ['text=Go&amp;list=myRewards', 'myRewards'],
        ];
    }

    /** @dataProvider for_list */
    public function test_the_shortcode_takes_a_name_or_items(string $variables, string $expected): void
    {
        $this->assertSame([$expected, 'reward in ' . $expected], $this->lists($this->shortcode($variables)));
    }

    /** @return array<string, array{string}> */
    public static function for_other_value(): array
    {
        return [
            'empty' => ['list='],
            'number' => ['list=5'],
            'text in quotes' => ['list=%22text%22'],
            'path' => ['list=my.rewards'],
            'part of a list' => ['list=myRewards.slice(0,3)'],
            'name and a line break' => ['list=myRewards%0A'],
            'second list' => ['list=myRewards&amp;list=a+b'],
        ];
    }

    /** @dataProvider for_other_value */
    public function test_the_shortcode_prints_nothing_for_any_other_value(string $variables): void
    {
        $this->assertSame('', $this->shortcode($variables));
    }

    public function test_the_list_and_the_other_variables_reach_the_template_whatever_the_output_separator(): void
    {
        $this->themeCopy(self::TEMPLATE, '<?php echo $list, " | ", $text, " | ", $rewards["min"];');

        $variables = 'text=A%26B%3BC&amp;list%5B%5D=A&amp;list%5B%5D=B&amp;rewards%5Bmin%5D=5';
        $separator = (string) ini_get('arg_separator.output');

        $this->assertSame('["A","B"] | A&B;C | 5', $this->shortcode($variables));

        ini_set('arg_separator.output', ';');

        try {
            $this->assertSame('["A","B"] | A&B;C | 5', $this->shortcode($variables));
        } finally {
            ini_set('arg_separator.output', $separator);
        }
    }

    /** @return array<string, array{string}> */
    public static function for_spelling(): array
    {
        return [
            'plain' => ['part/extra-rewards'],
            'dot first' => ['./part/extra-rewards'],
            'dot inside' => ['part/./extra-rewards'],
            'two slashes' => ['part//extra-rewards'],
            'dots and slashes' => ['.//part/.//./extra-rewards'],
            'capitals, the same file on some servers' => ['Part/Extra-Rewards'],
        ];
    }

    /** @dataProvider for_spelling */
    public function test_a_theme_copy_gets_the_checked_list(string $name): void
    {
        $this->themeCopy($name, '<?php echo "copy: ", $list ?? "default";');

        foreach ([[$this, 'shortcode'], [$this, 'template']] as $print) {
            $this->assertSame('copy: default', $print('', $name));
            $this->assertSame('copy: myRewards', $print('list=myRewards', $name));
            $this->assertSame('copy: ["A","B"]', $print('list=%5B%22A%22,%22B%22%5D', $name));
            $this->assertSame('copy: ["A","B"]', $print('list%5B%5D=A&list%5B%5D=B', $name));
            $this->assertSame('', $print('list=my.rewards', $name));
        }
    }

    public function test_an_old_theme_copy_shows_items_with_quotes_and_entities(): void
    {
        $this->themeCopy(self::TEMPLATE, self::OLD_COPY);

        $variables = http_build_query(['list' => (string) json_encode(['5" disc', '&quot;A&quot;', 'Tom & Jerry'])]);
        $expected = '["5u0022 disc","u0026quot;Au0026quot;","Tom & Jerry"]';

        foreach ([$this->shortcode($variables), $this->template($variables)] as $html) {
            $this->assertSame([$expected, 'reward in ' . $expected], $this->lists($html));
        }
    }

    public function test_the_shortcode_checks_the_list_of_another_template(): void
    {
        $this->themeCopy('part/my-rewards', '<?php echo "mine: ", $list ?? "default";');

        $this->assertSame('mine: default', $this->shortcode('', 'part/my-rewards'));
        $this->assertSame('mine: myRewards', $this->shortcode('list=myRewards', 'part/my-rewards'));
        $this->assertSame('', $this->shortcode('list=my.rewards', 'part/my-rewards'));
    }

    public function test_another_template_of_the_theme_gets_its_own_list(): void
    {
        $this->themeCopy('part/my-rewards', '<?php echo json_encode($list);');

        $this->assertSame('"my.rewards"', $this->template('list=my.rewards', 'part/my-rewards'));
        $this->assertSame('["A"]', $this->template('list%5B%5D=A', 'part/my-rewards'));
    }

    public function test_the_template_takes_the_default_for_null_and_no_object(): void
    {
        $print = function (?object $list): string {
            ob_start();
            Application::getInstance()->template(self::TEMPLATE, compact('list'));

            return (string) ob_get_clean();
        };

        $this->assertSame(['extraRewards', 'reward in extraRewards'], $this->lists($print(null)));
        $this->assertSame('', $print((object) ['first' => 'A']));
    }

    /** @return array<string, array{string}> */
    public static function for_text(): array
    {
        return [
            'double quote' => ['5" disc'],
            'single quote' => ["It's yours"],
            'ampersand' => ['Tom & Jerry, R&D'],
            'named entity' => ['&quot;A&quot;'],
            'numbered entity' => ['&#34;B&#34;'],
            'markup' => ['<b>A</b>'],
            'backslash' => ['A\\B'],
            'accents' => ["caf\u{e9} \u{2605}"],
        ];
    }

    /** @dataProvider for_text */
    public function test_a_text_reaches_the_page_as_saved(string $text): void
    {
        $variables = http_build_query(['list' => (string) json_encode([$text])]);

        foreach ([$this->shortcode($variables), $this->template($variables), $this->load([$text])] as $html) {
            [$list, $items] = $this->lists($html);

            $this->assertSame([$text], json_decode((string) $list));
            $this->assertSame('reward in ' . $list, $items);
        }
    }

    public function test_the_plugin_template_checks_the_list_itself(): void
    {
        $this->assertSame(['myRewards', 'reward in myRewards'], $this->lists($this->load('myRewards')));
        $this->assertSame(['["A"]', 'reward in ["A"]'], $this->lists($this->load(['A'])));
        $this->assertSame(['extraRewards', 'reward in extraRewards'], $this->lists($this->load(null)));

        foreach (['', '5', 'my.rewards', 5, (object) ['first' => 'A']] as $other) {
            $this->assertSame('', trim($this->load($other)));
        }
    }

    /** @return array<string, array{string}> what the site has in place of the class */
    public static function for_no_helper(): array
    {
        return [
            'no class' => [''],
            'the class of an earlier release' => ['namespace PBWebDev\CardanoPress\ISPO; class InputHelper {}'],
        ];
    }

    /**
     * The class can only be missing in a process that has not loaded it yet.
     *
     * @dataProvider for_no_helper
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_a_new_theme_copy_prints_nothing_without_the_helper(string $code): void
    {
        $file = (string) tempnam(get_temp_dir(), 'class-');
        file_put_contents($file, '<?php ' . $code);
        require $file;
        unlink($file);

        $loaders = spl_autoload_functions() ?: [];
        array_map('spl_autoload_unregister', $loaders);
        ob_start();

        (static function (): void {
            $list = 'myRewards';
            include dirname(__DIR__, 2) . '/templates/part/extra-rewards.php';
        })();

        $output = trim((string) ob_get_clean());
        array_map('spl_autoload_register', $loaders);

        $this->assertSame('', $output);
    }

    /** Makes a theme that holds its own copy of an ISPO template. */
    private function themeCopy(string $name, string $code): void
    {
        $this->theme = get_temp_dir() . uniqid('theme-');
        $file = $this->theme . '/cardanopress/ispo/' . $name . '.php';

        wp_mkdir_p(dirname($file));
        file_put_contents($file, $code);
        add_filter('stylesheet_directory', function (): string {
            return (string) $this->theme;
        });
        wp_set_template_globals();
    }

    private function shortcode(string $variables, string $name = self::TEMPLATE): string
    {
        return do_shortcode('[cp-ispo_template name="' . $name . '" variables="' . $variables . '"]');
    }

    private function template(string $variables, string $name = self::TEMPLATE): string
    {
        parse_str($variables, $parsed);
        /** @var array<string, mixed> $parsed */
        ob_start();
        Application::getInstance()->template($name, $parsed);

        return (string) ob_get_clean();
    }

    /**
     * The plugin's template, loaded by other code than ISPO's own.
     *
     * @param mixed $list
     */
    private function load($list): string
    {
        ob_start();
        (new TemplateLoader(Application::getInstance()->getTemplates()))->load(self::TEMPLATE, compact('list'));

        return (string) ob_get_clean();
    }

    /** @return array<int, string|true|null> the x-if and x-for values as a browser reads them */
    private function lists(string $html): array
    {
        $tags = new \WP_HTML_Tag_Processor($html);
        $lists = [];

        while ($tags->next_tag('template')) {
            $lists[] = $tags->get_attribute('x-if') ?? $tags->get_attribute('x-for');
        }

        return $lists;
    }
}
