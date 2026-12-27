<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Test\Unit\Observer;

use Dutify\LandedCost\Observer\AddDutiesToPaymentCart;
use Magento\Framework\DataObject;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Payment\Model\Cart;
use Magento\Payment\Model\Cart\SalesModel\SalesModelInterface;
use PHPUnit\Framework\TestCase;

class AddDutiesToPaymentCartTest extends TestCase
{
    public function testAddsEachChargedLine(): void
    {
        self::assertSame([['Duties', 1, 27.4], ['Fee', 1, 3.0]], $this->getAddedLines('ddp', 27.4, 3.0));
        self::assertSame([['Duties', 1, 30.4]], $this->getAddedLines('ddp', 30.4, 0.0));
    }

    public function testEstimatesAreNotCharged(): void
    {
        self::assertSame([], $this->getAddedLines('ddu', 27.4, 0.0));
    }

    /**
     * @return array<int, array{string, int, float}>
     */
    private function getAddedLines(string $mode, float $duties, float $handling): array
    {
        $salesModel = $this->createMock(SalesModelInterface::class);
        $salesModel->method('getTaxContainer')->willReturn(new DataObject([
            'dutify_mode' => $mode,
            'dutify_label' => 'Duties',
            'dutify_handling_label' => 'Fee',
            'base_dutify_amount' => $duties,
            'base_dutify_handling_amount' => $handling,
        ]));
        $lines = [];
        $cart = $this->createMock(Cart::class);
        $cart->method('getSalesModel')->willReturn($salesModel);
        $cart->method('addCustomItem')->willReturnCallback(
            static function ($name, $qty, $amount) use (&$lines): void {
                $lines[] = [$name, $qty, $amount];
            }
        );

        (new AddDutiesToPaymentCart())->execute(new Observer(['event' => new Event(['cart' => $cart])]));

        return $lines;
    }
}
