<?php declare(strict_types=1);

namespace Yireo\StoreViewCommands\Test\Unit\Console\Command;

use Magento\Framework\Filter\FilterManager;
use Magento\Framework\Filter\RemoveTags;
use Magento\Store\Model\Store;
use PHPUnit\Framework\MockObject\MockObject;
use Yireo\StoreViewCommands\Util\StoreViewNameFilter;

trait StoreMockTrait
{
    /**
     * @param array<string, mixed> $data
     */
    private function createStore(array $data, int $id = 0, bool $isDefault = false): Store&MockObject
    {
        $store = $this->getMockBuilder(Store::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getId', 'isDefault'])
            ->getMock();
        $store->setData($data);
        $store->method('getId')->willReturnCallback(fn () => $id);
        $store->method('isDefault')->willReturn($isDefault);

        return $store;
    }

    private function createNameFilter(): StoreViewNameFilter
    {
        $filterManager = $this->createMock(FilterManager::class);
        $filterManager->method('__call')
            ->willReturnCallback(fn (string $alias, array $arguments) => (new RemoveTags())->filter($arguments[0]));

        return new StoreViewNameFilter($filterManager);
    }
}
