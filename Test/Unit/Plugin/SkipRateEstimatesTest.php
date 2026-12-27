<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Test\Unit\Plugin;

use Dutify\LandedCost\Model\CartEstimateContext;
use Dutify\LandedCost\Plugin\SkipRateEstimates;
use Magento\Quote\Api\Data\AddressInterface;
use Magento\Quote\Api\Data\EstimateAddressInterface;
use Magento\Quote\Model\ShippingMethodManagement;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class SkipRateEstimatesTest extends TestCase
{
    #[TestWith(['estimateByExtendedAddress', AddressInterface::class])]
    #[TestWith(['estimateByAddress', EstimateAddressInterface::class])]
    #[TestWith(['estimateByAddressId', null])]
    public function testMarksRateListings(string $method, ?string $addressType): void
    {
        $address = $addressType ? $this->createMock($addressType) : 12;
        $this->assertTrue(method_exists(ShippingMethodManagement::class, $method), 'Magento renamed the method');
        $context = new CartEstimateContext();
        $proceed = function (...$arguments) use ($context, $address) {
            $this->assertSame([7, $address], $arguments);
            $this->assertTrue($context->isRatesOnly());

            return ['rate'];
        };

        $rates = (new SkipRateEstimates($context))->{'around' . ucfirst($method)}(
            $this->createMock(ShippingMethodManagement::class),
            $proceed,
            7,
            $address
        );
        $this->assertSame(['rate'], $rates);
        $this->assertFalse($context->isRatesOnly());
    }
}
