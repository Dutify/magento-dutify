<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Test\Unit\Model\Order;

use Dutify\LandedCost\Model\Order\CommentBuilder;
use Magento\Directory\Model\Currency;
use Magento\Framework\Escaper;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Sales\Model\Order;
use PHPUnit\Framework\TestCase;

class CommentBuilderTest extends TestCase
{
    private const BREAKDOWN = '{"calculation_id":"77","duty":6.8,"sales_tax":15.6,"additional_tax":5,"excise":0,'
        . '"handling":3,"hs_codes":[],"calculated_at":1}';

    public function testOrdersWithoutDutifyGetNoComment(): void
    {
        self::assertNull($this->build([]));
    }

    public function testExplainsChargedDuties(): void
    {
        $comment = (string)$this->build([
            'dutify_status' => 'calculated',
            'dutify_mode' => 'ddp',
            'dutify_label' => 'Duties <script>',
            'base_dutify_amount' => 27.4,
            'dutify_handling_label' => 'Fee',
            'base_dutify_handling_amount' => 3,
            'dutify_calculation_id' => '77',
            'dutify_breakdown' => self::BREAKDOWN,
        ]);

        self::assertStringContainsString('Charged at checkout: Duties &lt;script&gt; $27.40, Fee $3.00.', $comment);
        self::assertStringContainsString('<br>Duty: $6.80<br>Import tax: $15.60<br>', $comment);
        self::assertStringNotContainsString('Excise', $comment);
        self::assertStringContainsString('<a href="https://dutify.com/landed-cost-results/77">', $comment);
    }

    public function testExplainsEstimates(): void
    {
        $comment = (string)$this->build([
            'dutify_status' => 'calculated',
            'dutify_mode' => 'ddu',
            'dutify_label' => 'Duties',
            'base_dutify_amount' => 27.4,
            'dutify_breakdown' => 'not json',
        ]);

        self::assertStringContainsString('Duties: $27.40. This is an estimate', $comment);
        self::assertStringContainsString('pays it on delivery', $comment);
        self::assertStringNotContainsString('<a ', $comment);
    }

    public function testExplainsFailures(): void
    {
        self::assertStringContainsString(
            'none were charged',
            (string)$this->build(['dutify_status' => 'failed'])
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    private function build(array $data): ?string
    {
        $currency = $this->createMock(Currency::class);
        $currency->method('formatTxt')->willReturnCallback(static fn ($value) => sprintf('$%.2f', $value));
        $order = $this->createPartialMock(Order::class, ['getBaseCurrency']);
        $order->method('getBaseCurrency')->willReturn($currency);
        $order->addData($data);

        $escaper = $this->createMock(Escaper::class);
        $escaper->method('escapeHtml')->willReturnCallback(static fn ($value) => htmlspecialchars((string)$value));
        $escaper->method('escapeUrl')->willReturnArgument(0);

        return (new CommentBuilder(new Json(), $escaper))->build($order);
    }
}
