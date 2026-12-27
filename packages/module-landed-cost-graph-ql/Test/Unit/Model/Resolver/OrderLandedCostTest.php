<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCostGraphQl\Test\Unit\Model\Resolver;

use Dutify\LandedCostGraphQl\Model\LandedCostFormatter;
use Dutify\LandedCostGraphQl\Model\Resolver\OrderLandedCost;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Sales\Model\Order;
use PHPUnit\Framework\TestCase;

class OrderLandedCostTest extends TestCase
{
    public function testUsesTheOrderAmountsAndCurrency(): void
    {
        $order = $this->getMockBuilder(Order::class)
            ->disableOriginalConstructor()
            ->onlyMethods([])
            ->getMock();
        $order->setData([
            'dutify_mode' => 'ddu',
            'dutify_amount' => '27.4000',
            'dutify_label' => 'Payable on delivery',
            'order_currency_code' => 'EUR',
        ]);

        $result = $this->resolve(['model' => $order]);

        self::assertSame('DDU', $result['mode']);
        self::assertSame(['value' => 27.4, 'currency' => 'EUR'], $result['amount']);
    }

    public function testRequiresTheOrderModel(): void
    {
        $this->expectException(LocalizedException::class);

        $this->resolve([]);
    }

    /**
     * @param array<string, mixed> $value
     * @return array<string, mixed>|null
     */
    private function resolve(array $value): ?array
    {
        return (new OrderLandedCost(new LandedCostFormatter()))->resolve(
            $this->createStub(Field::class),
            null,
            $this->createStub(ResolveInfo::class),
            $value
        );
    }
}
