<?php declare(strict_types=1);

namespace Yireo\StoreViewCommands\Test\Integration\Console\Command;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Store\Api\GroupRepositoryInterface;
use Magento\Store\Model\ResourceModel\Store\CollectionFactory as StoreCollectionFactory;
use Magento\Store\Model\StoreManagerInterface;
use Magento\UrlRewrite\Model\UrlFinderInterface;
use Magento\UrlRewrite\Service\V1\Data\UrlRewrite;
use Magento\Store\Model\ResourceModel\Store as StoreResourceModel;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreFactory;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\StoreViewCommands\Console\Command\CreateStoreViewCommand;

/**
 * @magentoDbIsolation disabled
 * @magentoAppIsolation enabled
 */
class CreateStoreViewCommandTest extends TestCase
{
    use StoreViewCleanupTrait;

    public function testCreatesActiveStoreViewInDefaultGroup(): void
    {
        $commandTester = $this->execute(['code' => 'yireo_svc_create', 'name' => 'Yireo Test', 'website_id' => '1']);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $store = $this->loadStore('yireo_svc_create');
        $this->assertSame('Yireo Test', $store->getName());
        $this->assertSame(1, (int)$store->getWebsiteId());
        $this->assertSame(1, (int)$store->getGroupId());
        $this->assertSame(1, (int)$store->getIsActive());
        $this->assertStringContainsString('yireo_svc_create', $commandTester->getDisplay());
    }

    public function testStripsTagsFromName(): void
    {
        $commandTester = $this->execute([
            'code' => 'yireo_svc_tags',
            'name' => '<img src=x onerror=alert(1)><b>Clean</b>',
            'website_id' => '1',
        ]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertSame('Clean', $this->loadStore('yireo_svc_tags')->getName());
    }

    public function testRejectsNameThatIsEmptyAfterFiltering(): void
    {
        $commandTester = $this->execute(['code' => 'yireo_svc_empty', 'name' => '<b></b>', 'website_id' => '1']);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertSame(0, (int)$this->loadStore('yireo_svc_empty')->getId());
    }

    public function testCreatesInactiveStoreView(): void
    {
        $commandTester = $this->execute([
            'code' => 'yireo_svc_inactive',
            'name' => 'Inactive',
            'website_id' => '1',
            '--inactive' => true,
        ]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertSame(0, (int)$this->loadStore('yireo_svc_inactive')->getIsActive());
    }

    /**
     * @dataProvider invalidWebsiteIdProvider
     */
    public function testRejectsInvalidWebsiteId(string $websiteId): void
    {
        $commandTester = $this->execute(['code' => 'yireo_svc_website', 'name' => 'Test', 'website_id' => $websiteId]);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertSame(0, (int)$this->loadStore('yireo_svc_website')->getId());
    }

    public static function invalidWebsiteIdProvider(): array
    {
        return [['0'], ['-1'], ['abc'], ['1abc'], ['99999']];
    }

    public function testRejectsGroupOfAnotherWebsite(): void
    {
        $commandTester = $this->execute([
            'code' => 'yireo_svc_group',
            'name' => 'Test',
            'website_id' => '1',
            '--group-id' => '0',
        ]);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertSame(0, (int)$this->loadStore('yireo_svc_group')->getId());
    }

    public function testAcceptsGroupOfWebsite(): void
    {
        $commandTester = $this->execute([
            'code' => 'yireo_svc_group_ok',
            'name' => 'Test',
            'website_id' => '1',
            '--group-id' => '1',
        ]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertSame(1, (int)$this->loadStore('yireo_svc_group_ok')->getGroupId());
    }

    public function testRejectsInvalidCodeWithFriendlyError(): void
    {
        $commandTester = $this->execute(['code' => '1-invalid', 'name' => 'Test', 'website_id' => '1']);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('store code', $commandTester->getDisplay());
    }

    /**
     * @magentoDataFixture Magento/Store/_files/second_store_group_with_second_website.php
     */
    public function testRejectsGroupOfAnotherExistingWebsite(): void
    {
        $commandTester = $this->execute([
            'code' => 'yireo_svc_other_group',
            'name' => 'Test',
            'website_id' => '1',
            '--group-id' => (string)$this->getFixtureGroupId(),
        ]);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('does not belong to website 1', $commandTester->getDisplay());
        $this->assertSame(0, (int)$this->loadStore('yireo_svc_other_group')->getId());
    }

    /**
     * @magentoDataFixture Magento/Store/_files/second_store_group_with_second_website.php
     */
    public function testFirstStoreViewBecomesDefaultOfItsGroupAndIsResolvable(): void
    {
        $groupId = $this->getFixtureGroupId();
        $websiteId = $this->getFixtureWebsiteId();

        $commandTester = $this->execute([
            'code' => 'yireo_svc_first',
            'name' => 'First',
            'website_id' => (string)$websiteId,
            '--group-id' => (string)$groupId,
        ]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode(), $commandTester->getDisplay());
        $objectManager = Bootstrap::getObjectManager();
        $storeId = (int)$this->loadStore('yireo_svc_first')->getId();
        $groupRepository = $objectManager->get(GroupRepositoryInterface::class);
        $groupRepository->clean();
        $this->assertSame($storeId, (int)$groupRepository->get($groupId)->getDefaultStoreId());
        $store = $objectManager->get(StoreManagerInterface::class)->getStore('yireo_svc_first');
        $this->assertSame($storeId, (int)$store->getId());
        $this->assertSame($websiteId, (int)$store->getWebsiteId());
    }

    public function testRejectsDuplicateCode(): void
    {
        $input = ['code' => 'yireo_svc_duplicate', 'name' => 'Duplicate', 'website_id' => '1'];
        $this->assertSame(Command::SUCCESS, $this->execute($input)->getStatusCode());

        $commandTester = $this->execute($input);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringNotContainsString('Created store view', $commandTester->getDisplay());
        $collection = Bootstrap::getObjectManager()->get(StoreCollectionFactory::class)->create()
            ->addFieldToFilter('code', 'yireo_svc_duplicate');
        $this->assertSame(1, $collection->getSize());
    }

    /**
     * @magentoDataFixture Magento/Catalog/_files/product_simple.php
     */
    public function testGeneratesProductUrlRewritesForNewStoreView(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        if (!$objectManager->get(ModuleManager::class)->isEnabled('Magento_CatalogUrlRewrite')) {
            $this->markTestSkipped('Magento_CatalogUrlRewrite is not enabled');
        }

        $commandTester = $this->execute(['code' => 'yireo_svc_rewrites', 'name' => 'Rewrites', 'website_id' => '1']);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode(), $commandTester->getDisplay());
        $product = $objectManager->get(ProductRepositoryInterface::class)->get('simple');
        $rewrites = $objectManager->get(UrlFinderInterface::class)->findAllByData([
            UrlRewrite::ENTITY_TYPE => 'product',
            UrlRewrite::ENTITY_ID => (int)$product->getId(),
            UrlRewrite::STORE_ID => (int)$this->loadStore('yireo_svc_rewrites')->getId(),
        ]);
        $this->assertNotEmpty($rewrites);
        $requestPaths = array_map(fn (UrlRewrite $rewrite) => $rewrite->getRequestPath(), $rewrites);
        $this->assertContains($product->getUrlKey() . '.html', $requestPaths);
    }

    private function execute(array $input): CommandTester
    {
        $this->storeCodes[] = (string)$input['code'];
        $command = Bootstrap::getObjectManager()->create(CreateStoreViewCommand::class);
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
