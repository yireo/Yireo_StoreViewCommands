<?php declare(strict_types=1);

namespace Yireo\StoreViewCommands\Test\Unit\Util;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filter\FilterManager;
use Magento\Framework\Filter\RemoveTags;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yireo\StoreViewCommands\Util\StoreViewNameFilter;

final class StoreViewNameFilterTest extends TestCase
{
    #[DataProvider('validNameProvider')]
    public function testFiltersValidName(string $name, string $expected): void
    {
        $this->assertSame($expected, $this->createFilter()->filter($name));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function validNameProvider(): array
    {
        return [
            'plain name' => ['English', 'English'],
            'surrounding whitespace' => ["  \tEnglish\n ", 'English'],
            'inner whitespace is kept' => ['Store  View', 'Store  View'],
            'tags are removed' => ['<b>Bold</b> name', 'Bold name'],
            'script tag is removed' => ['<script>x</script>New name', 'xNew name'],
            'whitespace inside tags' => ['<b> Spaced </b>', 'Spaced'],
            'non-breaking spaces' => ["\u{00A0}Deutsch\u{00A0}", 'Deutsch'],
            'zero width and bom' => ["\u{200B}\u{FEFF}Français\u{200B}", 'Français'],
            'utf8 is kept' => ['Nederlands 漢字 é', 'Nederlands 漢字 é'],
            'max length multibyte' => [str_repeat('é', 255), str_repeat('é', 255)],
        ];
    }

    #[DataProvider('invalidNameProvider')]
    public function testRejectsInvalidName(string $name, string $message): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage($message);

        $this->createFilter()->filter($name);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidNameProvider(): array
    {
        return [
            'empty' => ['', 'may not be empty'],
            'whitespace only' => [" \t\n ", 'may not be empty'],
            'tags only' => ['<b></b>', 'may not be empty'],
            'tags around whitespace' => ['<b> </b>', 'may not be empty'],
            'non-breaking spaces only' => ["\u{00A0}\u{00A0}", 'may not be empty'],
            'zero width only' => ["\u{200B}\u{FEFF}", 'may not be empty'],
            'too long' => [str_repeat('a', 256), 'may not be longer than 255 characters'],
            'invalid utf8' => ["Foo\xC3\x28", 'must be valid UTF-8'],
        ];
    }

    private function createFilter(): StoreViewNameFilter
    {
        $filterManager = $this->createMock(FilterManager::class);
        $filterManager->method('__call')
            ->willReturnCallback(function (string $alias, array $arguments): string {
                $this->assertSame('removeTags', $alias);
                return (new RemoveTags())->filter($arguments[0]);
            });

        return new StoreViewNameFilter($filterManager);
    }
}
