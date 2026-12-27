<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Test\Unit\Model\Total\Creditmemo;

use Dutify\LandedCost\Model\Order\RefundAmount;
use Dutify\LandedCost\Model\Order\RefundContext;
use Dutify\LandedCost\Model\Total\Creditmemo\LandedCost;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Creditmemo;
use Magento\Sales\Model\Order\Creditmemo\Item as CreditmemoItem;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Order\Invoice\Item as InvoiceItem;
use Magento\Sales\Model\Order\Item as OrderItem;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class LandedCostTest extends TestCase
{
    /**
     * Refundable quantity by order item ID. Item 3 is a configurable's child, which has no refund of its own.
     */
    private const REFUNDABLE = [1 => 2.0, 2 => 1.0, 3 => 1.0, 4 => 0.0];

    /**
     * Collect and return the amount passed on, or false when duties are left alone.
     *
     * @param array<int, float> $quantities Refunded quantity by order item ID
     * @param array<int, float>|null $invoiced Quantity by order item ID, when refunding an invoice
     */
    private function collect(
        ?string $mode,
        array $quantities,
        ?float $requested = null,
        bool $refundAll = false,
        ?array $invoiced = null
    ): float|null|false {
        $orderItems = [];
        foreach (self::REFUNDABLE as $id => $quantity) {
            $orderItem = $this->createMock(OrderItem::class);
            $orderItem->method('getId')->willReturn($id);
            $orderItem->method('getQtyToRefund')->willReturn($quantity);
            $orderItem->method('isDummy')->willReturn($id === 3);
            $orderItems[$id] = $orderItem;
        }
        $order = $this->createMock(Order::class);
        $order->method('getAllItems')->willReturn($orderItems);
        $order->method('getData')->with('dutify_mode')->willReturn($mode);

        $creditmemo = $this->getMockBuilder(Creditmemo::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getOrder', 'getAllItems', 'getInvoice'])
            ->getMock();
        $creditmemo->method('getOrder')->willReturn($order);
        $creditmemo->method('getAllItems')->willReturn(array_map(function (int $id) use ($quantities) {
            $item = $this->createMock(CreditmemoItem::class);
            $item->method('getOrderItemId')->willReturn($id);
            $item->method('getQty')->willReturn($quantities[$id]);

            return $item;
        }, array_keys($quantities)));
        $creditmemo->setData('base_dutify_amount', 99);
        if ($invoiced !== null) {
            $invoice = $this->createMock(Invoice::class);
            $invoice->method('getAllItems')->willReturn(array_map(function (int $id) use ($invoiced, $orderItems) {
                $item = $this->createMock(InvoiceItem::class);
                $item->method('getOrderItem')->willReturn($orderItems[$id]);
                $item->method('getQty')->willReturn($invoiced[$id]);

                return $item;
            }, array_keys($invoiced)));
            $creditmemo->method('getInvoice')->willReturn($invoice);
        }

        $passed = false;
        $refundAmount = $this->createMock(RefundAmount::class);
        $refundAmount->method('apply')->willReturnCallback(
            function (Creditmemo $subject, ?float $amount) use (&$passed): void {
                $this->assertSame(0, $subject->getData('base_dutify_amount'), 'Collecting again must start clean');
                $passed = $amount;
            }
        );
        $context = new RefundContext();
        $context->run(
            $requested,
            $refundAll,
            static fn () => (new LandedCost($refundAmount, $context))->collect($creditmemo)
        );

        return $passed;
    }

    public function testOnlyChargedDutiesAreRefunded(): void
    {
        $everything = [1 => 2.0, 2 => 1.0];
        $this->assertNull($this->collect('ddp', $everything));
        $this->assertFalse($this->collect('ddu', $everything));
        $this->assertFalse($this->collect(null, $everything));
    }

    /**
     * @param array<int, float> $quantities
     */
    #[DataProvider('partialRefunds')]
    public function testUnattendedPartialRefundsLeaveDutiesOut(array $quantities): void
    {
        $this->assertSame(0.0, $this->collect('ddp', $quantities));
        $this->assertNull($this->collect('ddp', $quantities, null, true), 'The admin form offers everything left');
        $this->assertSame(5.0, $this->collect('ddp', $quantities, 5.0), 'A requested amount always counts');
    }

    /**
     * @return array<string, array{array<int, float>}>
     */
    public static function partialRefunds(): array
    {
        return [
            'goodwill without items' => [[]],
            'zero quantities' => [[1 => 0.0, 2 => 0.0]],
            'some items' => [[1 => 2.0]],
            'some of an item' => [[1 => 1.0, 2 => 1.0]],
        ];
    }

    public function testRequestedZeroRefundsNothing(): void
    {
        $this->assertSame(0.0, $this->collect('ddp', [1 => 2.0, 2 => 1.0], 0.0, true));
    }

    public function testInvoiceRefundsCoverTheInvoicedItems(): void
    {
        $this->assertNull($this->collect('ddp', [1 => 1.0], null, false, [1 => 1.0]));
        $this->assertSame(0.0, $this->collect('ddp', [1 => 1.0], null, false, [1 => 1.0, 2 => 1.0]));
        $this->assertNull(
            $this->collect('ddp', [1 => 2.0], null, false, [1 => 5.0]),
            'Items refunded earlier do not have to be refunded again'
        );
    }
}
