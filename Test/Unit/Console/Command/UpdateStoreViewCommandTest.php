<?php declare(strict_types=1);

namespace Yireo\StoreViewCommands\Test\Unit\Console\Command;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\Exception\AlreadyExistsException;
use Magento\Store\Model\ResourceModel\Store as StoreResourceModel;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\StoreViewCommands\Console\Command\UpdateStoreViewCommand;

final class UpdateStoreViewCommandTest extends TestCase
{
    use StoreMockTrait;

    private StoreResourceModel&MockObject $storeResourceModel;
    private TypeListInterface&MockObject $cacheTypeList;

    /**
     * @var Store[]
     */
    private array $stores = [];

    protected function setUp(): void
    {
        $this->storeResourceModel = $this->createMock(StoreResourceModel::class);
        $this->cacheTypeList = $this->createMock(TypeListInterface::class);
        $this->stores = [
            1 => $this->createStore(['code' => 'default', 'name' => 'Default', 'website_id' => '1'], 1, true),
            5 => $this->createStore(['code' => 'english', 'name' => 'English', 'website_id' => '1'], 5),
            6 => $this->createStore(['code' => 'german', 'name' => 'German', 'website_id' => '2'], 6),
        ];
    }

    public function testCommandDefinition(): void
    {
        $command = $this->createCommand();

        $this->assertSame('store:view:update', $command->getName());
        $this->assertSame(['id', 'code', 'name', 'website_id'], array_keys($command->getDefinition()->getArguments()));
        $this->assertTrue($command->getDefinition()->hasOption('force'));
    }

    #[DataProvider('identifierProvider')]
    public function testFindsStoreViewByIdOrCode(string $identifier): void
    {
        $this->storeResourceModel->expects($this->once())->method('save')->with($this->stores[5]);
        $this->cacheTypeList->expects($this->never())->method('cleanType');

        $commandTester = $this->execute(['id' => $identifier, 'code' => 'english', 'name' => '<i>Renamed</i>']);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertSame('Renamed', $this->stores[5]->getName());
        $this->assertStringContainsString('Updated store view "english" with ID 5', $commandTester->getDisplay());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function identifierProvider(): array
    {
        return ['id' => ['5'], 'code' => ['english']];
    }

    public function testCleansConfigCacheWhenCodeChanges(): void
    {
        $this->storeResourceModel->expects($this->once())->method('save');
        $this->cacheTypeList->expects($this->once())->method('cleanType')->with('config');

        $commandTester = $this->execute(['id' => 'english', 'code' => 'british', 'name' => 'British']);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertSame('british', $this->stores[5]->getCode());
        $this->assertStringContainsString('Updated store view "british" with ID 5', $commandTester->getDisplay());
    }

    #[DataProvider('unknownStoreViewProvider')]
    public function testReturnsInvalidForUnknownStoreView(string $identifier, string $websiteId): void
    {
        $this->storeResourceModel->expects($this->never())->method('save');

        $commandTester = $this->execute(['id' => $identifier, 'code' => 'x', 'name' => 'X', 'website_id' => $websiteId]);

        $this->assertSame(Command::INVALID, $commandTester->getStatusCode());
        $this->assertStringContainsString('No StoreView found', $commandTester->getDisplay());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function unknownStoreViewProvider(): array
    {
        return [
            'unknown code' => ['unknown', '1'],
            'unknown id' => ['99', '1'],
            'id with trailing characters' => ['5abc', '1'],
            'store view of another website' => ['german', '1'],
            'unknown website' => ['english', '3'],
        ];
    }

    public function testAcceptsWebsiteIdWithLeadingZero(): void
    {
        $this->storeResourceModel->expects($this->once())->method('save')->with($this->stores[6]);

        $commandTester = $this->execute(['id' => 'german', 'code' => 'german', 'name' => 'Deutsch', 'website_id' => '02']);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
    }

    #[DataProvider('invalidWebsiteIdProvider')]
    public function testRejectsInvalidWebsiteId(string $websiteId): void
    {
        $this->storeResourceModel->expects($this->never())->method('save');

        $commandTester = $this->execute(['id' => 'english', 'code' => 'english', 'name' => 'X', 'website_id' => $websiteId]);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('website ID must be a positive integer', $commandTester->getDisplay());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidWebsiteIdProvider(): array
    {
        return ['zero' => ['0'], 'negative' => ['-1'], 'letters' => ['abc'], 'space' => [' 1'], 'empty' => ['']];
    }

    public function testRefusesToChangeCodeOfDefaultStoreViewWithoutForce(): void
    {
        $this->storeResourceModel->expects($this->never())->method('save');
        $this->cacheTypeList->expects($this->never())->method('cleanType');

        $commandTester = $this->execute(['id' => 'default', 'code' => 'main', 'name' => 'Main']);

        $this->assertSame(Command::INVALID, $commandTester->getStatusCode());
        $this->assertStringContainsString('--force', $commandTester->getDisplay());
        $this->assertSame('default', $this->stores[1]->getCode());
    }

    public function testRenamesDefaultStoreViewWithoutForceWhenCodeIsUnchanged(): void
    {
        $this->storeResourceModel->expects($this->once())->method('save');

        $commandTester = $this->execute(['id' => 'default', 'code' => 'default', 'name' => 'Main']);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
    }

    public function testChangesCodeOfDefaultStoreViewWithForce(): void
    {
        $this->storeResourceModel->expects($this->once())->method('save');
        $this->cacheTypeList->expects($this->once())->method('cleanType')->with('config');

        $commandTester = $this->execute(['id' => '1', 'code' => 'main', 'name' => 'Main', '--force' => true]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertSame('main', $this->stores[1]->getCode());
    }

    public function testFailsWithEscapedMessageWhenSaveFails(): void
    {
        $this->storeResourceModel->method('save')
            ->willThrowException(new AlreadyExistsException(__('Code <info>x</info> exists')));
        $this->cacheTypeList->expects($this->never())->method('cleanType');

        $commandTester = $this->execute(['id' => 'english', 'code' => 'german', 'name' => 'English']);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('Code <info>x</info> exists', $commandTester->getDisplay());
        $this->assertStringNotContainsString('Updated store view', $commandTester->getDisplay());
    }

    public function testRejectsEmptyName(): void
    {
        $this->storeResourceModel->expects($this->never())->method('save');

        $commandTester = $this->execute(['id' => 'english', 'code' => 'english', 'name' => '<b> </b>']);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('may not be empty', $commandTester->getDisplay());
    }

    /**
     * @param array<string, mixed> $input
     */
    private function execute(array $input): CommandTester
    {
        $commandTester = new CommandTester($this->createCommand());
        $commandTester->execute($input + ['website_id' => '1']);

        return $commandTester;
    }

    private function createCommand(): UpdateStoreViewCommand
    {
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStores')->willReturn($this->stores);

        return new UpdateStoreViewCommand(
            $this->storeResourceModel,
            $storeManager,
            $this->createNameFilter(),
            $this->cacheTypeList
        );
    }
}
