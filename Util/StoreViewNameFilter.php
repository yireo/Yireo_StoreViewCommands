<?php declare(strict_types=1);

namespace Yireo\StoreViewCommands\Util;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filter\FilterManager;

class StoreViewNameFilter
{
    private const MAX_LENGTH = 255;
    private const TRIM_PATTERN = '/^[\s\p{Z}\p{C}]+|[\s\p{Z}\p{C}]+$/u';

    public function __construct(
        private FilterManager $filterManager
    ) {
    }

    /**
     * @throws LocalizedException
     */
    public function filter(string $name): string
    {
        $name = $this->trim((string)$this->filterManager->removeTags($this->trim($name)));
        if ($name === '') {
            throw new LocalizedException(__('The store view name may not be empty'));
        }

        if (mb_strlen($name) > self::MAX_LENGTH) {
            throw new LocalizedException(
                __('The store view name may not be longer than %1 characters', self::MAX_LENGTH)
            );
        }

        return $name;
    }

    /**
     * @throws LocalizedException
     */
    private function trim(string $name): string
    {
        $trimmed = preg_replace(self::TRIM_PATTERN, '', $name);
        if ($trimmed === null) {
            throw new LocalizedException(__('The store view name must be valid UTF-8'));
        }

        return $trimmed;
    }
}
