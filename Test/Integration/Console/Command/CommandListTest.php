<?php declare(strict_types=1);

namespace Yireo\StoreViewCommands\Test\Integration\Console\Command;

use Magento\Framework\Console\CommandListInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Yireo\StoreViewCommands\Console\Command\CreateStoreViewCommand;
use Yireo\StoreViewCommands\Console\Command\DetailStoreViewCommand;
use Yireo\StoreViewCommands\Console\Command\UpdateStoreViewCommand;

final class CommandListTest extends TestCase
{
    /**
     * @dataProvider commandProvider
     * @param class-string<Command> $className
     */
    public function testCommandIsRegistered(string $itemName, string $className, string $commandName): void
    {
        $commands = Bootstrap::getObjectManager()->get(CommandListInterface::class)->getCommands();
        $command = $commands[$itemName] ?? null;

        $this->assertInstanceOf($className, $command);
        $this->assertSame($commandName, $command->getName());
    }

    /**
     * @return array<string, array{string, class-string<Command>, string}>
     */
    public static function commandProvider(): array
    {
        return [
            'create' => ['Yireo_StoreViewCommands::createStoreView', CreateStoreViewCommand::class, 'store:view:create'],
            'update' => ['Yireo_StoreViewCommands::updateStoreView', UpdateStoreViewCommand::class, 'store:view:update'],
            'detail' => ['Yireo_StoreViewCommands::detailStoreView', DetailStoreViewCommand::class, 'store:view:detail'],
        ];
    }
}
