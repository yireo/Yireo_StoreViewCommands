<?php declare(strict_types=1);

namespace Yireo\StoreViewCommands\Test\Integration\Console\Command;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Store\Model\ResourceModel\Store as StoreResourceModel;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreFactory;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\StoreViewCommands\Console\Command\CreateStoreViewCommand;
use Yireo\StoreViewCommands\Console\Command\UpdateStoreViewCommand;

/**
 * @magentoDbIsolation disabled
 * @magentoAppIsolation enabled
 */
class UpdateStoreViewCommandTest extends TestCase
{
    use StoreViewCleanupTrait;

    private TypeListInterface&MockObject $cacheTypeList;

    protected function setUp(): void
    {
        $this->cacheTypeList = $this->createMock(TypeListInterface::class);
    }

    public function testUpdatesStoreViewByCode(): void
    {
        $this->createStoreView('yireo_svu_code');
        $this->storeCodes[] = 'yireo_svu_code_new';
        $this->cacheTypeList->expects($this->once())->method('cleanType')->with('config');

        $commandTester = $this->execute([
            'id' => 'yireo_svu_code',
            'code' => 'yireo_svu_code_new',
            'name' => '<script>x</script>New name',
            'website_id' => '1',
        ]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $store = $this->loadStore('yireo_svu_code_new');
        $this->assertGreaterThan(0, (int)$store->getId());
        $this->assertSame('xNew name', $store->getName());
        $this->assertSame(0, (int)$this->loadStore('yireo_svu_code')->getId());
        $this->assertStringContainsString(
            sprintf('Updated store view "yireo_svu_code_new" with ID %d', $store->getId()),
            $commandTester->getDisplay()
        );
    }

    public function testUpdatesStoreViewByIdWithoutCleaningCacheWhenCodeIsUnchanged(): void
    {
        $storeId = $this->createStoreView('yireo_svu_id');
        $this->cacheTypeList->expects($this->never())->method('cleanType');

        $commandTester = $this->execute([
            'id' => (string)$storeId,
            'code' => 'yireo_svu_id',
            'name' => 'Renamed',
            'website_id' => '1',
        ]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertSame('Renamed', $this->loadStore('yireo_svu_id')->getName());
    }

    public function testDoesNotMatchIdWithTrailingCharacters(): void
    {
        $storeId = $this->createStoreView('yireo_svu_loose');

        $commandTester = $this->execute([
            'id' => $storeId . 'abc',
            'code' => 'yireo_svu_loose',
            'name' => 'Renamed',
            'website_id' => '1',
        ]);

        $this->assertSame(Command::INVALID, $commandTester->getStatusCode());
        $this->assertSame('Original', $this->loadStore('yireo_svu_loose')->getName());
    }

    public function testDoesNotMatchStoreViewOfAnotherWebsite(): void
    {
        $this->createStoreView('yireo_svu_website');

        $commandTester = $this->execute([
            'id' => 'yireo_svu_website',
            'code' => 'yireo_svu_website',
            'name' => 'Renamed',
            'website_id' => '2',
        ]);

        $this->assertSame(Command::INVALID, $commandTester->getStatusCode());
    }

    public function testRefusesToChangeCodeOfDefaultStoreViewWithoutForce(): void
    {
        $this->storeCodes[] = 'yireo_svu_default';
        $this->cacheTypeList->expects($this->never())->method('cleanType');

        $commandTester = $this->execute([
            'id' => 'default',
            'code' => 'yireo_svu_default',
            'name' => 'Default Store View',
            'website_id' => '1',
        ]);

        $this->assertSame(Command::INVALID, $commandTester->getStatusCode());
        $this->assertStringContainsString('--force', $commandTester->getDisplay());
        $this->assertGreaterThan(0, (int)$this->loadStore('default')->getId());
    }

    public function testRejectsEmptyName(): void
    {
        $this->createStoreView('yireo_svu_empty');

        $commandTester = $this->execute([
            'id' => 'yireo_svu_empty',
            'code' => 'yireo_svu_empty',
            'name' => '   ',
            'website_id' => '1',
        ]);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertSame('Original', $this->loadStore('yireo_svu_empty')->getName());
    }

    /**
     * @magentoDataFixture Magento/Store/_files/second_website_with_two_stores.php
     */
    public function testUpdatesStoreViewOfAnotherWebsite(): void
    {
        $websiteId = (string)$this->getFixtureWebsiteId();

        $commandTester = $this->execute([
            'id' => 'fixture_second_store',
            'code' => 'fixture_second_store',
            'name' => 'Second Renamed',
            'website_id' => $websiteId,
        ]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode(), $commandTester->getDisplay());
        $this->assertSame('Second Renamed', $this->loadStore('fixture_second_store')->getName());

        $commandTester = $this->execute([
            'id' => 'fixture_second_store',
            'code' => 'fixture_second_store',
            'name' => 'Wrong website',
            'website_id' => '1',
        ]);
        $this->assertSame(Command::INVALID, $commandTester->getStatusCode());
        $this->assertSame('Second Renamed', $this->loadStore('fixture_second_store')->getName());
    }

    /**
     * @magentoDataFixture Magento/Store/_files/second_store_group_with_second_website.php
     */
    public function testChangesCodeOfDefaultStoreViewOfGroupOnlyWithForce(): void
    {
        $websiteId = $this->getFixtureWebsiteId();
        $this->createStoreView('yireo_svu_group_default', $websiteId, $this->getFixtureGroupId());
        $this->storeCodes[] = 'yireo_svu_group_forced';
        $input = [
            'id' => 'yireo_svu_group_default',
            'code' => 'yireo_svu_group_forced',
            'name' => 'Forced',
            'website_id' => (string)$websiteId,
        ];

        $commandTester = $this->execute($input);
        $this->assertSame(Command::INVALID, $commandTester->getStatusCode(), $commandTester->getDisplay());
        $this->assertGreaterThan(0, (int)$this->loadStore('yireo_svu_group_default')->getId());

        $this->cacheTypeList->expects($this->once())->method('cleanType')->with('config');
        $commandTester = $this->execute($input + ['--force' => true]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode(), $commandTester->getDisplay());
        $this->assertSame('Forced', $this->loadStore('yireo_svu_group_forced')->getName());
        $this->assertSame(0, (int)$this->loadStore('yireo_svu_group_default')->getId());
    }

    public function testRejectsCodeOfAnotherStoreView(): void
    {
        $this->createStoreView('yireo_svu_dup_a');
        $this->createStoreView('yireo_svu_dup_b');
        $this->cacheTypeList->expects($this->never())->method('cleanType');

        $commandTester = $this->execute([
            'id' => 'yireo_svu_dup_a',
            'code' => 'yireo_svu_dup_b',
            'name' => 'Renamed',
            'website_id' => '1',
        ]);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertSame('Original', $this->loadStore('yireo_svu_dup_a')->getName());
        $this->assertSame('Original', $this->loadStore('yireo_svu_dup_b')->getName());
    }

    public function testAcceptsWebsiteIdWithLeadingZero(): void
    {
        $this->createStoreView('yireo_svu_zero');

        $commandTester = $this->execute([
            'id' => 'yireo_svu_zero',
            'code' => 'yireo_svu_zero',
            'name' => 'Renamed',
            'website_id' => '01',
        ]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode(), $commandTester->getDisplay());
        $this->assertSame('Renamed', $this->loadStore('yireo_svu_zero')->getName());
    }

    /**
     * @dataProvider invalidWebsiteIdProvider
     */
    public function testRejectsInvalidWebsiteId(string $websiteId): void
    {
        $this->createStoreView('yireo_svu_invalid_website');

        $commandTester = $this->execute([
            'id' => 'yireo_svu_invalid_website',
            'code' => 'yireo_svu_invalid_website',
            'name' => 'Renamed',
            'website_id' => $websiteId,
        ]);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('website ID must be a positive integer', $commandTester->getDisplay());
        $this->assertSame('Original', $this->loadStore('yireo_svu_invalid_website')->getName());
    }

    public static function invalidWebsiteIdProvider(): array
    {
        return [[' 1'], ['0'], ['abc']];
    }

    private function createStoreView(string $code, int $websiteId = 1, ?int $groupId = null): int
    {
        $this->storeCodes[] = $code;
        $command = Bootstrap::getObjectManager()->create(CreateStoreViewCommand::class);
        $commandTester = new CommandTester($command);
        $input = ['code' => $code, 'name' => 'Original', 'website_id' => (string)$websiteId];
        if ($groupId !== null) {
            $input['--group-id'] = (string)$groupId;
        }

        $commandTester->execute($input);
        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode(), $commandTester->getDisplay());

        return (int)$this->loadStore($code)->getId();
    }

    private function execute(array $input): CommandTester
    {
        $command = Bootstrap::getObjectManager()->create(
            UpdateStoreViewCommand::class,
            ['cacheTypeList' => $this->cacheTypeList]
        );
        $commandTester = new CommandTester($command);
        $commandTester->execute($input);

        return $commandTester;
    }

    private function loadStore(string $code): Store
    {
        $objectManager = Bootstrap::getObjectManager();
        $store = $objectManager->get(StoreFactory::class)->create();
        $objectManager->get(StoreResourceModel::class)->load($store, $code, 'code');

        return $store;
    }
}
