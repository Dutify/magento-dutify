<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Test\Unit\Model\Order;

use Dutify\LandedCost\Model\Order\DutyBalance;
use Dutify\LandedCost\Model\Order\RefundAmount;
use Magento\Directory\Model\Currency;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Creditmemo;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RefundAmountTest extends TestCase
{
    private const LEFT = [
        'base_dutify_amount' => 38.6,
        'dutify_amount' => 30.88,
        'base_dutify_handling_amount' => 3.0,
        'dutify_handling_amount' => 2.4,
    ];

    /**
     * @param array<int, float> $expected Base duties, duties, base handling, handling
     */
    #[DataProvider('amounts')]
    public function testSplitsTheAmountAndUpdatesTotals(?float $input, array $expected): void
    {
        $creditmemo = $this->createCreditmemo();

        $this->createRefundAmount(self::LEFT)->apply($creditmemo, $input);

        self::assertEqualsWithDelta($expected[0], $creditmemo->getData('base_dutify_amount'), 0.0001);
        self::assertEqualsWithDelta($expected[1], $creditmemo->getData('dutify_amount'), 0.0001);
        self::assertEqualsWithDelta($expected[2], $creditmemo->getData('base_dutify_handling_amount'), 0.0001);
        self::assertEqualsWithDelta($expected[3], $creditmemo->getData('dutify_handling_amount'), 0.0001);
        self::assertEqualsWithDelta(100 + $expected[0] + $expected[2], $creditmemo->getBaseGrandTotal(), 0.0001);
        self::assertEqualsWithDelta(80 + $expected[1] + $expected[3], $creditmemo->getGrandTotal(), 0.0001);
        self::assertSame('Duties', $creditmemo->getData('dutify_label'));
    }

    /**
     * @return array<string, array{float|null, array<int, float>}>
     */
    public static function amounts(): array
    {
        return [
            'everything by default' => [null, [38.6, 30.88, 3.0, 2.4]],
            'nothing' => [0.0, [0.0, 0.0, 0.0, 0.0]],
            'part of the duties' => [11.11, [11.11, 8.89, 0.0, 0.0]],
            'all duties, keep the fee' => [38.6, [38.6, 30.88, 0.0, 0.0]],
            'part of the fee' => [40.1, [38.6, 30.88, 1.5, 1.2]],
        ];
    }

    public function testApplyingAgainReplacesTheEarlierAmount(): void
    {
        $creditmemo = $this->createCreditmemo();
        $refundAmount = $this->createRefundAmount(self::LEFT);

        $refundAmount->apply($creditmemo);
        $refundAmount->apply($creditmemo, 10.0);

        self::assertEqualsWithDelta(110.0, $creditmemo->getBaseGrandTotal(), 0.0001);
        self::assertEqualsWithDelta(88.0, $creditmemo->getGrandTotal(), 0.0001);
    }

    #[DataProvider('invalidAmounts')]
    public function testRejectsAmountsOutsideWhatIsLeft(float $input, string $message): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage($message);

        $this->createRefundAmount(self::LEFT)->apply($this->createCreditmemo(), $input);
    }

    /**
     * @return array<string, array{float, string}>
     */
    public static function invalidAmounts(): array
    {
        return [
            'negative' => [-1.0, 'cannot be negative'],
            'one cent too much' => [41.61, 'allowed to refund is: $41.60'],
        ];
    }

    private function createCreditmemo(): Creditmemo
    {
        $currency = $this->createMock(Currency::class);
        $currency->method('formatTxt')->willReturnCallback(static fn ($value) => sprintf('$%.2f', $value));
        $order = $this->createPartialMock(Order::class, ['getBaseCurrency']);
        $order->method('getBaseCurrency')->willReturn($currency);
        $order->setData('dutify_label', 'Duties');

        $creditmemo = $this->createPartialMock(Creditmemo::class, ['getOrder', 'getInvoice']);
        $creditmemo->method('getOrder')->willReturn($order);
        $creditmemo->setBaseGrandTotal(100);
        $creditmemo->setGrandTotal(80);

        return $creditmemo;
    }

    /**
     * @param array<string, float> $left
     */
    private function createRefundAmount(array $left): RefundAmount
    {
        $balance = $this->createMock(DutyBalance::class);
        $balance->method('getRefundable')->willReturn($left);
        $priceCurrency = $this->createMock(PriceCurrencyInterface::class);
        $priceCurrency->method('round')->willReturnCallback(static fn ($value) => round((float)$value, 2));

        return new RefundAmount($balance, $priceCurrency);
    }
}
