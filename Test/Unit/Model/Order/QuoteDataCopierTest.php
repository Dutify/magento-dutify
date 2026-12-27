<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Test\Unit\Model\Order;

use Dutify\LandedCost\Model\Config;
use Dutify\LandedCost\Model\Order\ChangedTotalGuard;
use Dutify\LandedCost\Model\Order\DutiesException;
use Dutify\LandedCost\Model\Order\QuoteDataCopier;
use Dutify\LandedCost\Observer\CopyQuoteDataToMultishippingOrder;
use Dutify\LandedCost\Observer\CopyQuoteDataToOrder;
use Dutify\LandedCost\Test\Unit\ItemBuilderTrait;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address\Item as AddressItem;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Item as OrderItem;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class QuoteDataCopierTest extends TestCase
{
    use ItemBuilderTrait;

    private const CALCULATED = [
        'dutify_amount' => 30.4,
        'base_dutify_amount' => 15.2,
        'dutify_handling_amount' => 6.0,
        'base_dutify_handling_amount' => 3.0,
        'dutify_mode' => 'ddp',
        'dutify_label' => 'Duties',
        'dutify_handling_label' => 'Handling',
        'dutify_status' => 'calculated',
        'dutify_calculation_id' => '77',
        'dutify_request_hash' => 'hash',
        'dutify_breakdown' => '{"duty":1}',
    ];

    /**
     * @param OrderItem[] $items
     */
    private function order(array $items = []): Order
    {
        $order = $this->getMockBuilder(Order::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getAllItems'])
            ->getMock();
        $order->method('getAllItems')->willReturn($items);

        return $order;
    }

    private function orderItem(int $quoteItemId): OrderItem
    {
        $item = $this->getMockBuilder(OrderItem::class)->disableOriginalConstructor()->onlyMethods([])->getMock();
        $item->setData('quote_item_id', $quoteItemId);

        return $item;
    }

    private function copier(bool $block = false, ?ChangedTotalGuard $guard = null): QuoteDataCopier
    {
        $config = $this->createMock(Config::class);
        $config->method('isCheckoutBlockedOnFailure')->with(1)->willReturn($block);

        return new QuoteDataCopier($config, $guard ?? $this->createMock(ChangedTotalGuard::class));
    }

    public function testCopiesTheResultAndHsCodes(): void
    {
        $known = $this->orderItem(11);
        $removed = $this->orderItem(12);
        $quoteItem = $this->item($this->product(), ['dutify_hs_code' => '4202.92']);
        $order = $this->order([$known, $removed]);

        $this->copier(true)->copy($this->quote(), $this->address(self::CALCULATED, [$quoteItem]), $order);

        foreach (self::CALCULATED as $field => $value) {
            $this->assertSame($value, $order->getData($field), $field);
        }
        $this->assertSame('4202.92', $known->getData('dutify_hs_code'));
        $this->assertNull($removed->getData('dutify_hs_code'));
    }

    public function testMultishippingOrdersGetTheHsCodeOfTheirDestination(): void
    {
        $addressItem = $this->getMockBuilder(AddressItem::class)
            ->disableOriginalConstructor()->onlyMethods([])->getMock();
        $addressItem->setData(['id' => 900, 'quote_item_id' => 11, 'dutify_hs_code' => 'GB-CODE']);
        $orderItem = $this->orderItem(11);

        $this->copier()->copy(
            $this->quote(),
            $this->address(self::CALCULATED, [$addressItem]),
            $this->order([$orderItem])
        );
        $this->assertSame('GB-CODE', $orderItem->getData('dutify_hs_code'));
    }

    #[TestWith(['failed', 'try again in a minute'])]
    #[TestWith(['rejected', 'contact us'])]
    public function testBlocksTheOrderOnlyWhenConfigured(string $status, string $message): void
    {
        $address = $this->address(['dutify_status' => $status, 'dutify_amount' => 0] + self::CALCULATED);
        $order = $this->order();

        $this->copier()->copy($this->quote(), $address, $order);
        $this->assertSame($status, $order->getData('dutify_status'));
        $this->assertNull($order->getData('dutify_breakdown'), 'An older breakdown must not reach the order');

        $this->expectException(DutiesException::class);
        $this->expectExceptionMessage($message);
        $this->copier(true)->copy($this->quote(), $address, $this->order());
    }

    public function testAsksTheGuardBeforeTouchingTheOrder(): void
    {
        $quote = $this->quote();
        $address = $this->address(self::CALCULATED);
        $order = $this->order();
        $guard = $this->createMock(ChangedTotalGuard::class);
        $guard->expects($this->once())->method('check')->with($quote, $address)
            ->willThrowException(new DutiesException(__('changed')));

        try {
            $this->copier(false, $guard)->copy($quote, $address, $order);
            $this->fail('The order must be refused');
        } catch (DutiesException) {
            $this->assertNull($order->getData('dutify_amount'));
        }
    }

    public function testIgnoresLeftoversWhenDutiesDoNotApply(): void
    {
        $order = $this->order();
        $this->copier(true)->copy($this->quote(), $this->address(['dutify_status' => null] + self::CALCULATED), $order);

        foreach (array_keys(self::CALCULATED) as $field) {
            $this->assertNull($order->getData($field), $field);
        }
    }

    #[DataProvider('orderEvents')]
    public function testObservers(string $class, bool $virtual, ?string $addressType, bool $copies): void
    {
        $shipping = $this->address();
        $quote = $this->getMockBuilder(Quote::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isVirtual', 'getShippingAddress'])
            ->getMock();
        $quote->method('isVirtual')->willReturn($virtual);
        $quote->method('getShippingAddress')->willReturn($shipping);
        $address = $addressType === null ? $shipping : $this->address(['address_type' => $addressType]);
        $order = $this->order();

        $copier = $this->createMock(QuoteDataCopier::class);
        $copier->expects($copies ? $this->once() : $this->never())->method('copy')->with($quote, $address, $order);
        $event = new Event(['quote' => $quote, 'order' => $order, 'address' => $address]);

        (new $class($copier))->execute(new Observer(['event' => $event]));
    }

    /**
     * @return array<string, array{class-string, bool, ?string, bool}>
     */
    public static function orderEvents(): array
    {
        return [
            'physical order' => [CopyQuoteDataToOrder::class, false, null, true],
            'virtual order' => [CopyQuoteDataToOrder::class, true, null, false],
            'multishipping' => [CopyQuoteDataToMultishippingOrder::class, false, 'shipping', true],
            'multishipping virtual items' => [CopyQuoteDataToMultishippingOrder::class, false, 'billing', false],
        ];
    }
}
