<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Setup\Patch\Data;

use Dutify\LandedCost\Model\Cache\Type\LandedCost;
use Magento\Framework\App\Cache\StateInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Psr\Log\LoggerInterface;

/**
 * Switches the Dutify cache type on.
 *
 * Magento leaves new cache types off when a module is added to an existing store. Without this
 * cache, repeated cart estimates would each use a paid calculation.
 */
class EnableCacheType implements DataPatchInterface
{
    /**
     * @param StateInterface $cacheState
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly StateInterface $cacheState,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @inheritdoc
     */
    public function apply(): self
    {
        try {
            $this->cacheState->setEnabled(LandedCost::TYPE_IDENTIFIER, true);
            $this->cacheState->persist();
        } catch (\Exception $e) {
            // app/etc can be read-only during a deployment. That must not stop the upgrade.
            $this->logger->warning(
                'The Dutify cache type could not be enabled. Run "bin/magento cache:enable '
                . LandedCost::TYPE_IDENTIFIER . '". ' . $e->getMessage()
            );
        }

        return $this;
    }

    /**
     * @inheritdoc
     */
    public static function getDependencies(): array
    {
        return [];
    }

    /**
     * @inheritdoc
     */
    public function getAliases(): array
    {
        return [];
    }
}
