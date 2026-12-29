<?php

namespace Tests\Unit;

use PBWebDev\CardanoPress\ISPO\InputHelper;
use PHPUnit\Framework\TestCase;

class InputHelperTest extends TestCase
{
    protected function tearDown(): void
    {
        parent::tearDown();
        $_POST = [];
    }

    public function test_returns_null_for_missing_key(): void
    {
        $_POST = [];

        $this->assertNull(InputHelper::sanitizePostString('stakeAddress'));
    }

    public function test_returns_null_for_array_value(): void
    {
        $_POST = ['stakeAddress' => ['injected']];

        $this->assertNull(InputHelper::sanitizePostString('stakeAddress'));
    }

    public function test_returns_sanitized_string(): void
    {
        $_POST = ['stakeAddress' => 'stake1uxyz123'];

        $this->assertSame('stake1uxyz123', InputHelper::sanitizePostString('stakeAddress'));
    }

    public function test_applies_wp_unslash(): void
    {
        $_POST = ['stakeAddress' => 'stake1\\\' test'];

        $result = InputHelper::sanitizePostString('stakeAddress');

        $this->assertNotNull($result);
        $this->assertStringNotContainsString('\\', $result);
    }

    /** @return array<string, array{mixed, string}> value => the list on the page */
    public static function for_list(): array
    {
        return [
            'name' => ['extraRewards', 'extraRewards'],
            'name with an underscore and digits' => ['_my_Rewards2', '_my_Rewards2'],
            'array' => [['A', 'B'], '["A","B"]'],
            'array with keys' => [['first' => 'A'], '{"first":"A"}'],
            'empty array' => [[], '[]'],
            'JSON array' => ['["A", "B"]', '["A","B"]'],
            'JSON object' => ['{"first":"A"}', '{"first":"A"}'],
            'JSON object with numbers as keys' => ['{"0":"A"}', '{"0":"A"}'],
            'empty JSON object' => ['{}', '{}'],
        ];
    }

    /**
     * @dataProvider for_list
     * @param mixed $value
     */
    public function test_a_list_is_a_name_or_items($value, string $expected): void
    {
        $this->assertSame($expected, InputHelper::listNameOrItems($value));
    }

    /** @return array<string, array{mixed}> */
    public static function for_other_value(): array
    {
        return [
            'null' => [null],
            'true' => [true],
            'integer' => [5],
            'object' => [(object) ['first' => 'A']],
            'object with a text form' => [new \ArrayObject(['A'])],
            'empty text' => [''],
            'number as text' => ['5'],
            'text in quotes' => ['"text"'],
            'path' => ['my.rewards'],
            'name that starts with a digit' => ['2rewards'],
            'name with an accent' => ["r\u{e9}wards"],
            'name with a byte of another charset' => ["r\xe9wards"],
            'name and a line break' => ["rewards\n"],
            'name and a space' => ['rewards '],
            'two names' => ['rewards, others'],
            'incomplete JSON' => ['["A"'],
            'JSON and more' => ['["A"].length'],
        ];
    }

    /**
     * @dataProvider for_other_value
     * @param mixed $value
     */
    public function test_any_other_value_is_no_list($value): void
    {
        $this->assertSame('', InputHelper::listNameOrItems($value));
    }

    /** @return array<string, array{string, string}> text => its form in the list */
    public static function for_text(): array
    {
        return [
            'double quote' => ['5" disc', '["5\u0022 disc"]'],
            'single quote' => ["It's yours", '["It\'s yours"]'],
            'ampersand' => ['Tom & Jerry', '["Tom & Jerry"]'],
            'ampersand and a letter' => ['R&D', '["R\u0026D"]'],
            'named entity' => ['&quot;', '["\u0026quot;"]'],
            'numbered entity' => ['&#34;', '["\u0026#34;"]'],
            'markup' => ['<b>A</b>', '["<b>A</b>"]'],
            'backslash' => ['A\\B', '["A\\\\B"]'],
            'accents' => ["caf\u{e9} \u{2605}", "[\"caf\u{e9} \u{2605}\"]"],
        ];
    }

    /** @dataProvider for_text */
    public function test_a_text_in_the_list_stays_the_same_text(string $text, string $expected): void
    {
        $list = InputHelper::listNameOrItems([$text]);

        $this->assertSame($expected, $list);
        $this->assertSame([$text], json_decode($list));
        $this->assertSame($expected, InputHelper::listNameOrItems($list), 'A second pass changes nothing');
    }
}
