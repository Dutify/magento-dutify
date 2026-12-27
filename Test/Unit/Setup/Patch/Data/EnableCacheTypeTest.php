<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Test\Unit\Setup\Patch\Data;

use Dutify\LandedCost\Setup\Patch\Data\EnableCacheType;
use Magento\Framework\App\Cache\StateInterface;
use Magento\Framework\Exception\FileSystemException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class EnableCacheTypeTest extends TestCase
{
    public function testEnablesTheCacheType(): void
    {
        $state = $this->createMock(StateInterface::class);
        $state->expects($this->once())->method('setEnabled')->with('dutify_landed_cost', true);
        $state->expects($this->once())->method('persist');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('warning');

        (new EnableCacheType($state, $logger))->apply();
    }

    public function testAReadOnlyDeploymentStillUpgrades(): void
    {
        $state = $this->createMock(StateInterface::class);
        $state->expects($this->once())->method('persist')
            ->willThrowException(new FileSystemException(__('not writable')));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')
            ->with($this->stringContains('cache:enable dutify_landed_cost'));

        (new EnableCacheType($state, $logger))->apply();
    }
}
