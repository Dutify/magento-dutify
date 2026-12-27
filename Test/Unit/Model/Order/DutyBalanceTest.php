<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Test\Unit\Model\Order;

use Dutify\LandedCost\Model\Order\DutyBalance;
use Magento\Framework\DataObject;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\ResourceModel\Order\Creditmemo\Collection as CreditmemoCollection;
use Magento\Sales\Model\ResourceModel\Order\Creditmemo\CollectionFactory as CreditmemoCollectionFactory;
use Magento\Sales\Model\ResourceModel\Order\Invoice\Collection as InvoiceCollection;
use Magento\Sales\Model\ResourceModel\Order\Invoice\CollectionFactory as InvoiceCollectionFactory;
use PHPUnit\Framework\TestCase;

class DutyBalanceTest extends TestCase
{
    public function testNothingIsInvoicedForAnUnsavedOrder(): void
    {
        $order = $this->createPartialMock(Order::class, ['getId']);
        $order->method('getId')->willReturn(null);

        self::assertFalse($this->createBalance([['base_dutify_amount' => 30.4]], [])->isInvoiced($order));
    }

    public function testInvoicesWithoutDutiesDoNotCount(): void
    {
        self::assertFalse($this->createBalance([['base_dutify_amount' => null]], [])->isInvoiced($this->order()));
        self::assertTrue(
            $this->createBalance([[], ['base_dutify_handling_amount' => '3.0000']], [])->isInvoiced($this->order())
        );
    }

    public function testRefundableIsInvoicedMinusRefunded(): void
    {
        $balance = $this->createBalance(
            [['base_dutify_amount' => 27.4, 'dutify_amount' => 21.92, 'base_dutify_handling_amount' => 3]],
            [['base_dutify_amount' => 10, 'dutify_amount' => 8], ['base_dutify_amount' => 0.4]]
        );

        $refundable = $balance->getRefundable($this->order());

        self::assertEqualsWithDelta(17.0, $refundable['base_dutify_amount'], 0.00001);
        self::assertEqualsWithDelta(13.92, $refundable['dutify_amount'], 0.00001);
        self::assertEqualsWithDelta(3.0, $refundable['base_dutify_handling_amount'], 0.00001);
    }

    public function testOnlyPaidInvoicesCanBeRefundedButOpenOnesCountAsInvoiced(): void
    {
        $open = ['base_dutify_amount' => 30.4, 'state' => Invoice::STATE_OPEN];
        self::assertTrue($this->createBalance([$open], [])->isInvoiced($this->order()));
        self::assertSame(0.0, $this->createBalance([$open], [])->getRefundable($this->order())['base_dutify_amount']);

        $cancelled = ['base_dutify_amount' => 30.4, 'state' => Invoice::STATE_CANCELED];
        self::assertFalse($this->createBalance([$cancelled], [])->isInvoiced($this->order()));
    }

    public function testRefundForAnInvoiceIsLimitedToThatInvoice(): void
    {
        $invoice = $this->createPartialMock(Invoice::class, []);

        $refundable = $this->createBalance([['base_dutify_amount' => 30.4]], [])
            ->getRefundable($this->order(), $invoice);

        self::assertSame(0.0, $refundable['base_dutify_amount']);
    }

    private function order(): Order
    {
        $order = $this->createPartialMock(Order::class, ['getId']);
        $order->method('getId')->willReturn(1);

        return $order;
    }

    /**
     * @param array<int, array<string, mixed>> $invoices
     * @param array<int, array<string, mixed>> $creditmemos
     */
    private function createBalance(array $invoices, array $creditmemos): DutyBalance
    {
        $invoiceFactory = $this->createMock(InvoiceCollectionFactory::class);
        $invoiceFactory->method('create')->willReturn($this->collection(InvoiceCollection::class, $invoices));
        $creditmemoFactory = $this->createMock(CreditmemoCollectionFactory::class);
        $creditmemoFactory->method('create')
            ->willReturn($this->collection(CreditmemoCollection::class, $creditmemos));

        return new DutyBalance($invoiceFactory, $creditmemoFactory);
    }

    /**
     * @param class-string $class
     * @param array<int, array<string, mixed>> $rows
     */
    private function collection(string $class, array $rows): object
    {
        $collection = $this->createMock($class);
        $collection->method('setOrderFilter')->willReturnSelf();
        $rows = array_map(static fn (array $row) => $row + ['state' => Invoice::STATE_PAID], $rows);
        $collection->method('addFieldToFilter')->willReturnCallback(
            function (string $field, array $condition) use (&$rows, $collection) {
                self::assertSame('state', $field);
                $rows = array_filter($rows, static fn (array $row) => isset($condition['eq'])
                    ? $row['state'] === $condition['eq']
                    : $row['state'] !== $condition['neq']);

                return $collection;
            }
        );
        $collection->method('getIterator')->willReturnCallback(static function () use (&$rows) {
            return new \ArrayIterator(array_map(static fn (array $row) => new DataObject($row), $rows));
        });

        return $collection;
    }
}
