<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCostGraphQl\Test\Unit\Model\Resolver;

use Dutify\LandedCostGraphQl\Model\LandedCostFormatter;
use Dutify\LandedCostGraphQl\Model\Resolver\CartLandedCost;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use PHPUnit\Framework\TestCase;

class CartLandedCostTest extends TestCase
{
    public function testUsesTheShippingAddressAndTheCartCurrency(): void
    {
        $address = $this->getMockBuilder(Address::class)
            ->disableOriginalConstructor()
            ->onlyMethods([])
            ->getMock();
        $address->setData(['dutify_mode' => 'ddp', 'dutify_amount' => 30.4, 'dutify_label' => 'Duties']);
        $quote = $this->createQuote(false);
        $quote->method('getShippingAddress')->willReturn($address);
        $quote->setData('quote_currency_code', 'EUR');

        $result = $this->resolve(['model' => $quote]);

        self::assertSame(['value' => 30.4, 'currency' => 'EUR'], $result['amount']);
    }

    public function testVirtualCartHasNoDuties(): void
    {
        $quote = $this->createQuote(true);
        $quote->expects(self::never())->method('getShippingAddress');

        self::assertNull($this->resolve(['model' => $quote]));
    }

    public function testRequiresTheCartModel(): void
    {
        $this->expectException(LocalizedException::class);

        $this->resolve([]);
    }

    private function createQuote(bool $isVirtual): Quote&\PHPUnit\Framework\MockObject\MockObject
    {
        $quote = $this->getMockBuilder(Quote::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isVirtual', 'getShippingAddress'])
            ->getMock();
        $quote->method('isVirtual')->willReturn($isVirtual);

        return $quote;
    }

    /**
     * @param array<string, mixed> $value
     * @return array<string, mixed>|null
     */
    private function resolve(array $value): ?array
    {
        return (new CartLandedCost(new LandedCostFormatter()))->resolve(
            $this->createStub(Field::class),
            null,
            $this->createStub(ResolveInfo::class),
            $value
        );
    }
}
