<?php declare(strict_types=1);

namespace Yireo\StoreViewCommands\Test\Unit\Console\Command;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Api\Data\GroupInterface;
use Magento\Store\Api\Data\WebsiteInterface;
use Magento\Store\Api\GroupRepositoryInterface;
use Magento\Store\Api\WebsiteRepositoryInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\StoreViewCommands\Console\Command\DetailStoreViewCommand;

final class DetailStoreViewCommandTest extends TestCase
{
    use StoreMockTrait;

    private StoreManagerInterface&MockObject $storeManager;

    /**
     * @var array<int|string, Store>
     */
    private array $stores = [];

    protected function setUp(): void
    {
        $admin = $this->createStore(['code' => 'admin', 'name' => 'Admin', 'website_id' => 0, 'group_id' => 0], 0);
        $english = $this->createStore(
            ['code' => 'english', 'name' => 'English', 'is_active' => 1, 'website_id' => 1, 'group_id' => 1],
            5
        );
        $hidden = $this->createStore(
            ['code' => 'hidden', 'name' => '<error>Hidden</error>', 'is_active' => 0, 'website_id' => 1, 'group_id' => 1],
            6
        );
        $this->stores = [0 => $admin, 'admin' => $admin, 5 => $english, 'english' => $english, 'hidden' => $hidden];

        $this->storeManager = $this->createMock(StoreManagerInterface::class);
        $this->storeManager->method('getStore')->willReturnCallback(function ($identifier) {
            return $this->stores[$identifier] ?? throw NoSuchEntityException::singleField('code', $identifier);
        });
    }

    public function testCommandDefinition(): void
    {
        $command = $this->createCommand();

        $this->assertSame('store:view:detail', $command->getName());
        $this->assertSame(['code'], array_keys($command->getDefinition()->getArguments()));
    }

    #[DataProvider('identifierProvider')]
    public function testShowsDetailsByIdOrCode(string $identifier): void
    {
        $commandTester = $this->execute($identifier);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertSame(
            implode(PHP_EOL, [
                'Store View ID: 5',
                'Store View Code: english',
                'Store View Name: English',
                'Active: yes',
                'Website: Main Website (1)',
                'Store Group: Main Store (1)',
            ]) . PHP_EOL,
            $commandTester->getDisplay()
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function identifierProvider(): array
    {
        return ['id' => ['5'], 'code' => ['english']];
    }

    public function testShowsInactiveStoreViewWithEscapedName(): void
    {
        $commandTester = new CommandTester($this->createCommand());
        $commandTester->execute(['code' => 'hidden'], ['decorated' => true]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertStringContainsString('Active: no', $commandTester->getDisplay());
        $this->assertStringContainsString('Store View Name: <error>Hidden</error>', $commandTester->getDisplay());
    }

    #[DataProvider('adminProvider')]
    public function testRejectsAdminStoreView(string $identifier): void
    {
        $commandTester = $this->execute($identifier);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('The admin store view can not be shown', $commandTester->getDisplay());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function adminProvider(): array
    {
        return ['id' => ['0'], 'code' => ['admin']];
    }

    #[DataProvider('invalidIdentifierProvider')]
    public function testRejectsInvalidIdentifierWithoutLookup(string $identifier): void
    {
        $this->storeManager = $this->createMock(StoreManagerInterface::class);
        $this->storeManager->expects($this->never())->method('getStore');

        $commandTester = $this->execute($identifier);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('Invalid store view ID or code', $commandTester->getDisplay());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidIdentifierProvider(): array
    {
        return [
            'empty' => [''],
            'leading space' => [' 5'],
            'decimal' => ['5.0'],
            'exponent' => ['5e0'],
            'starts with digit' => ['5abc'],
            'dash' => ['eng-lish'],
        ];
    }

    public function testFailsForUnknownStoreView(): void
    {
        $commandTester = $this->execute('unknown');

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('No such entity', $commandTester->getDisplay());
        $this->assertStringNotContainsString('Store View ID', $commandTester->getDisplay());
    }

    private function execute(string $identifier): CommandTester
    {
        $commandTester = new CommandTester($this->createCommand());
        $commandTester->execute(['code' => $identifier]);

        return $commandTester;
    }

    private function createCommand(): DetailStoreViewCommand
    {
        $website = $this->createMock(WebsiteInterface::class);
        $website->method('getId')->willReturn(1);
        $website->method('getName')->willReturn('Main Website');
        $websiteRepository = $this->createMock(WebsiteRepositoryInterface::class);
        $websiteRepository->method('getById')->with(1)->willReturn($website);

        $group = $this->createMock(GroupInterface::class);
        $group->method('getId')->willReturn(1);
        $group->method('getName')->willReturn('Main Store');
        $groupRepository = $this->createMock(GroupRepositoryInterface::class);
        $groupRepository->method('get')->with(1)->willReturn($group);

        return new DetailStoreViewCommand($this->storeManager, $websiteRepository, $groupRepository);
    }
}
