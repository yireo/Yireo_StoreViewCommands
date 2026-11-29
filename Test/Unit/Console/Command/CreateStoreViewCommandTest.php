<?php declare(strict_types=1);

namespace Yireo\StoreViewCommands\Test\Unit\Console\Command;

use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\Config\ScopeInterface;
use Magento\Framework\Exception\AlreadyExistsException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Api\Data\GroupInterface;
use Magento\Store\Api\Data\WebsiteInterface;
use Magento\Store\Api\GroupRepositoryInterface;
use Magento\Store\Api\WebsiteRepositoryInterface;
use Magento\Store\Model\ResourceModel\Store as StoreResourceModel;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\StoreViewCommands\Console\Command\CreateStoreViewCommand;

final class CreateStoreViewCommandTest extends TestCase
{
    use StoreMockTrait;

    private Store&MockObject $store;
    private StoreResourceModel&MockObject $storeResourceModel;
    private WebsiteRepositoryInterface&MockObject $websiteRepository;
    private GroupRepositoryInterface&MockObject $groupRepository;
    private State&MockObject $appState;
    private ScopeInterface&MockObject $configScope;
    private ?string $currentScope = 'global';
    private ?string $emulatedArea = null;

    protected function setUp(): void
    {
        $this->store = $this->createStore([], 7);
        $this->storeResourceModel = $this->createMock(StoreResourceModel::class);
        $this->websiteRepository = $this->createMock(WebsiteRepositoryInterface::class);
        $this->groupRepository = $this->createMock(GroupRepositoryInterface::class);
        $this->appState = $this->createMock(State::class);
        $this->configScope = $this->createMock(ScopeInterface::class);

        $this->currentScope = 'global';
        $this->emulatedArea = null;
        $this->configScope->method('getCurrentScope')->willReturnCallback(fn () => $this->currentScope);
        $this->configScope->method('setCurrentScope')
            ->willReturnCallback(function (string $scope) {
                $this->currentScope = $scope;
            });
        $this->appState->method('emulateAreaCode')
            ->willReturnCallback(function (string $areaCode, callable $callback) {
                $this->emulatedArea = $areaCode;
                try {
                    return $callback();
                } finally {
                    $this->emulatedArea = null;
                }
            });

        $this->websiteRepository->method('getById')->willReturnCallback(function (int $websiteId) {
            if ($websiteId !== 1) {
                throw NoSuchEntityException::singleField('id', $websiteId);
            }

            return $this->createWebsite(1, 1);
        });
        $this->groupRepository->method('get')->willReturnCallback(function (int $groupId) {
            return match ($groupId) {
                1 => $this->createGroup(1, 1),
                2 => $this->createGroup(2, 2),
                default => throw NoSuchEntityException::singleField('id', $groupId),
            };
        });
    }

    public function testCommandDefinition(): void
    {
        $command = $this->createCommand();
        $definition = $command->getDefinition();

        $this->assertSame('store:view:create', $command->getName());
        $this->assertSame(['code', 'name', 'website_id'], array_keys($definition->getArguments()));
        $this->assertTrue($definition->getArgument('code')->isRequired());
        $this->assertTrue($definition->hasOption('group-id'));
        $this->assertTrue($definition->hasOption('inactive'));
    }

    public function testCreatesStoreViewInDefaultGroupWithinAdminhtmlArea(): void
    {
        $this->storeResourceModel->expects($this->once())->method('save')
            ->with($this->store)
            ->willReturnCallback(function () {
                $this->assertSame(Area::AREA_ADMINHTML, $this->emulatedArea);
                $this->assertSame(Area::AREA_ADMINHTML, $this->currentScope);
                return $this->storeResourceModel;
            });

        $commandTester = $this->execute(['code' => 'english', 'name' => ' <b>English</b> ', 'website_id' => '1']);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertSame('english', $this->store->getCode());
        $this->assertSame('English', $this->store->getName());
        $this->assertSame(1, $this->store->getWebsiteId());
        $this->assertSame(1, $this->store->getGroupId());
        $this->assertSame(1, $this->store->getIsActive());
        $this->assertSame(0, $this->store->getSortOrder());
        $this->assertSame('global', $this->currentScope);
        $this->assertStringContainsString('Created store view "english" with ID 7', $commandTester->getDisplay());
    }

    public function testCreatesInactiveStoreView(): void
    {
        $this->storeResourceModel->expects($this->once())->method('save');

        $commandTester = $this->execute([
            'code' => 'english',
            'name' => 'English',
            'website_id' => '1',
            '--inactive' => true,
        ]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertSame(0, $this->store->getIsActive());
    }

    public function testCreatesStoreViewInGivenGroup(): void
    {
        $this->storeResourceModel->expects($this->once())->method('save');

        $commandTester = $this->execute([
            'code' => 'english',
            'name' => 'English',
            'website_id' => '1',
            '--group-id' => '1',
        ]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertSame(1, $this->store->getGroupId());
    }

    #[DataProvider('invalidWebsiteIdProvider')]
    public function testRejectsInvalidWebsiteIdWithoutLookup(string $websiteId): void
    {
        $websiteRepository = $this->createMock(WebsiteRepositoryInterface::class);
        $websiteRepository->expects($this->never())->method('getById');
        $this->websiteRepository = $websiteRepository;
        $this->storeResourceModel->expects($this->never())->method('save');

        $commandTester = $this->execute(['code' => 'english', 'name' => 'English', 'website_id' => $websiteId]);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('website ID must be a positive integer', $commandTester->getDisplay());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidWebsiteIdProvider(): array
    {
        return ['zero' => ['0'], 'negative' => ['-1'], 'letters' => ['abc'], 'mixed' => ['1abc'], 'space' => [' 1']];
    }

    public function testFailsForUnknownWebsite(): void
    {
        $this->storeResourceModel->expects($this->never())->method('save');

        $commandTester = $this->execute(['code' => 'english', 'name' => 'English', 'website_id' => '42']);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
    }

    public function testFailsForWebsiteWithoutDefaultGroup(): void
    {
        $websiteRepository = $this->createMock(WebsiteRepositoryInterface::class);
        $websiteRepository->method('getById')->willReturn($this->createWebsite(3, 0));
        $this->websiteRepository = $websiteRepository;
        $this->storeResourceModel->expects($this->never())->method('save');

        $commandTester = $this->execute(['code' => 'english', 'name' => 'English', 'website_id' => '3']);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('Website 3 has no default store group', $commandTester->getDisplay());
    }

    #[DataProvider('invalidGroupIdProvider')]
    public function testRejectsInvalidGroupId(string $groupId): void
    {
        $this->storeResourceModel->expects($this->never())->method('save');

        $commandTester = $this->execute([
            'code' => 'english',
            'name' => 'English',
            'website_id' => '1',
            '--group-id' => $groupId,
        ]);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('store group ID must be a positive integer', $commandTester->getDisplay());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidGroupIdProvider(): array
    {
        return ['zero' => ['0'], 'negative' => ['-2'], 'letters' => ['abc'], 'mixed' => ['1abc']];
    }

    public function testRejectsGroupOfAnotherWebsite(): void
    {
        $this->storeResourceModel->expects($this->never())->method('save');

        $commandTester = $this->execute([
            'code' => 'english',
            'name' => 'English',
            'website_id' => '1',
            '--group-id' => '2',
        ]);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('Store group 2 does not belong to website 1', $commandTester->getDisplay());
    }

    public function testRejectsEmptyName(): void
    {
        $this->storeResourceModel->expects($this->never())->method('save');

        $commandTester = $this->execute(['code' => 'english', 'name' => "\u{00A0}", 'website_id' => '1']);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('may not be empty', $commandTester->getDisplay());
    }

    public function testEscapesErrorMessageAndRestoresScopeWhenSaveFails(): void
    {
        $this->storeResourceModel->method('save')
            ->willThrowException(new AlreadyExistsException(__('Code <error>x</error> exists')));

        $commandTester = $this->execute(['code' => 'english', 'name' => 'English', 'website_id' => '1']);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('Code <error>x</error> exists', $commandTester->getDisplay());
        $this->assertSame('global', $this->currentScope);
        $this->assertNull($this->emulatedArea);
    }

    /**
     * @param array<string, mixed> $input
     */
    private function execute(array $input): CommandTester
    {
        $commandTester = new CommandTester($this->createCommand());
        $commandTester->execute($input);

        return $commandTester;
    }

    private function createCommand(): CreateStoreViewCommand
    {
        $storeFactory = $this->createMock(StoreFactory::class);
        $storeFactory->method('create')->willReturn($this->store);

        return new CreateStoreViewCommand(
            $storeFactory,
            $this->storeResourceModel,
            $this->websiteRepository,
            $this->groupRepository,
            $this->createNameFilter(),
            $this->appState,
            $this->configScope
        );
    }

    private function createWebsite(int $id, int $defaultGroupId): WebsiteInterface
    {
        $website = $this->createMock(WebsiteInterface::class);
        $website->method('getId')->willReturn($id);
        $website->method('getDefaultGroupId')->willReturn($defaultGroupId);

        return $website;
    }

    private function createGroup(int $id, int $websiteId): GroupInterface
    {
        $group = $this->createMock(GroupInterface::class);
        $group->method('getId')->willReturn($id);
        $group->method('getWebsiteId')->willReturn($websiteId);

        return $group;
    }
}
