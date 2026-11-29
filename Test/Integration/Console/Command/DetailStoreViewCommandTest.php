<?php declare(strict_types=1);

namespace Yireo\StoreViewCommands\Test\Integration\Console\Command;

use Magento\Store\Model\ResourceModel\Store as StoreResourceModel;
use Magento\Store\Model\StoreFactory;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\StoreViewCommands\Console\Command\CreateStoreViewCommand;
use Yireo\StoreViewCommands\Console\Command\DetailStoreViewCommand;

/**
 * @magentoDbIsolation disabled
 * @magentoAppIsolation enabled
 */
class DetailStoreViewCommandTest extends TestCase
{
    use StoreViewCleanupTrait;

    public function testShowsDetailsOfStoreView(): void
    {
        $commandTester = $this->execute('default');

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $display = $commandTester->getDisplay();
        $this->assertStringContainsString('Store View ID: 1', $display);
        $this->assertStringContainsString('Store View Code: default', $display);
        $this->assertStringContainsString('Active: yes', $display);
        $this->assertStringContainsString('Website: ', $display);
        $this->assertStringContainsString('Store Group: ', $display);
    }

    public function testEscapesConsoleFormattingInStoredValues(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $this->storeCodes[] = 'yireo_svd_escape';
        $store = $objectManager->get(StoreFactory::class)->create();
        $store->setData([
            'code' => 'yireo_svd_escape',
            'name' => '<error>Injected</error>',
            'website_id' => 1,
            'group_id' => 1,
            'is_active' => 1,
        ]);
        $objectManager->get(StoreResourceModel::class)->save($store);
        $objectManager->get(StoreManagerInterface::class)->reinitStores();

        $commandTester = $this->execute('yireo_svd_escape', ['decorated' => true]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertStringContainsString('Store View Name: <error>Injected</error>', $commandTester->getDisplay());
    }

    public function testShowsDetailsOfStoreViewById(): void
    {
        $commandTester = $this->execute('1');

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertStringContainsString('Store View Code: default', $commandTester->getDisplay());
    }

    public function testShowsInactiveStoreView(): void
    {
        $this->storeCodes[] = 'yireo_svd_inactive';
        $command = Bootstrap::getObjectManager()->create(CreateStoreViewCommand::class);
        $createTester = new CommandTester($command);
        $createTester->execute([
            'code' => 'yireo_svd_inactive',
            'name' => 'Inactive',
            'website_id' => '1',
            '--inactive' => true,
        ]);
        $this->assertSame(Command::SUCCESS, $createTester->getStatusCode(), $createTester->getDisplay());

        $commandTester = $this->execute('yireo_svd_inactive');

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertStringContainsString('Store View Name: Inactive', $commandTester->getDisplay());
        $this->assertStringContainsString('Active: no', $commandTester->getDisplay());
    }

    /**
     * @dataProvider adminIdentifierProvider
     */
    public function testRejectsAdminStoreView(string $identifier): void
    {
        $commandTester = $this->execute($identifier);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('The admin store view can not be shown', $commandTester->getDisplay());
    }

    public static function adminIdentifierProvider(): array
    {
        return [['admin'], ['0']];
    }

    /**
     * @dataProvider unknownIdentifierProvider
     */
    public function testFailsForUnknownStoreView(string $identifier, string $message): void
    {
        $commandTester = $this->execute($identifier);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString($message, $commandTester->getDisplay());
        $this->assertStringNotContainsString('Store View ID', $commandTester->getDisplay());
    }

    public static function unknownIdentifierProvider(): array
    {
        return [
            'unknown code' => ['yireo_svd_unknown', 'store'],
            'unknown id' => ['99999', 'store'],
            'empty' => ['', 'Invalid store view ID or code'],
            'invalid characters' => ['1 OR 1=1', 'Invalid store view ID or code'],
        ];
    }

    private function execute(string $code, array $options = []): CommandTester
    {
        $command = Bootstrap::getObjectManager()->create(DetailStoreViewCommand::class);
        $commandTester = new CommandTester($command);
        $commandTester->execute(['code' => $code], $options + ['verbosity' => OutputInterface::VERBOSITY_NORMAL]);

        return $commandTester;
    }
}
