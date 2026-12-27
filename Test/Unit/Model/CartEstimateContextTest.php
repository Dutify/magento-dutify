<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Test\Unit\Model;

use Dutify\LandedCost\Model\CartEstimateContext;
use Dutify\LandedCost\Plugin\MarkCartEstimate;
use Magento\Checkout\Api\Data\TotalsInformationInterface;
use Magento\Checkout\Api\TotalsInformationManagementInterface;
use Magento\Quote\Api\Data\TotalsInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class CartEstimateContextTest extends TestCase
{
    public function testPluginMarksOnlyItsOwnCall(): void
    {
        $context = new CartEstimateContext();
        $totals = $this->createMock(TotalsInterface::class);
        $information = $this->createMock(TotalsInformationInterface::class);
        $proceed = function ($cartId, $passed) use ($context, $totals, $information) {
            $this->assertTrue($context->isActive());
            $this->assertSame([5, $information], [$cartId, $passed]);

            return $totals;
        };

        $result = (new MarkCartEstimate($context))->aroundCalculate(
            $this->createMock(TotalsInformationManagementInterface::class),
            $proceed,
            5,
            $information
        );

        $this->assertSame($totals, $result);
        $this->assertFalse($context->isActive());
    }

    public function testIsResetAfterAnError(): void
    {
        $context = new CartEstimateContext();
        try {
            $context->run(static fn () => throw new \RuntimeException('x'));
        } catch (\RuntimeException) {
            $this->assertFalse($context->isActive());

            return;
        }
        $this->fail('The error must reach the caller');
    }
}
