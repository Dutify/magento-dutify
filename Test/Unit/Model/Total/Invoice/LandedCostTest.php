<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Test\Unit\Model\Total\Invoice;

use Dutify\LandedCost\Model\Order\DutyBalance;
use Dutify\LandedCost\Model\Total\Invoice\LandedCost;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Invoice;
use PHPUnit\Framework\TestCase;

class LandedCostTest extends TestCase
{
    public function testFirstInvoiceCarriesEverything(): void
    {
        $invoice = $this->collect('ddp', false);

        self::assertSame(30.4, $invoice->getData('base_dutify_amount'));
        self::assertSame(3.0, $invoice->getData('base_dutify_handling_amount'));
        self::assertSame('Duties', $invoice->getData('dutify_label'));
        self::assertEqualsWithDelta(77.4, $invoice->getBaseGrandTotal(), 0.0001);
        self::assertEqualsWithDelta(61.92, $invoice->getGrandTotal(), 0.0001);
    }

    public function testLaterInvoicesDoNotChargeAgain(): void
    {
        $invoice = $this->collect('ddp', true);

        self::assertNull($invoice->getData('base_dutify_amount'));
        self::assertSame(44, $invoice->getBaseGrandTotal());
    }

    public function testEstimatesAreNeverInvoiced(): void
    {
        self::assertSame(44, $this->collect('ddu', false)->getBaseGrandTotal());
    }

    private function collect(string $mode, bool $isInvoiced): Invoice
    {
        $order = $this->createPartialMock(Order::class, []);
        $order->addData([
            'dutify_mode' => $mode,
            'dutify_label' => 'Duties',
            'base_dutify_amount' => 30.4,
            'dutify_amount' => 24.32,
            'base_dutify_handling_amount' => 3,
            'dutify_handling_amount' => 2.4,
        ]);
        $invoice = $this->createPartialMock(Invoice::class, ['getOrder']);
        $invoice->method('getOrder')->willReturn($order);
        $invoice->setBaseGrandTotal(44);
        $invoice->setGrandTotal(35.2);
        $balance = $this->createMock(DutyBalance::class);
        $balance->method('isInvoiced')->willReturn($isInvoiced);

        (new LandedCost($balance))->collect($invoice);

        return $invoice;
    }
}
