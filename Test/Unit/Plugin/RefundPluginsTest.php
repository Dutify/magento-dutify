<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Test\Unit\Plugin;

use Dutify\LandedCost\Model\Order\RefundContext;
use Dutify\LandedCost\Plugin\UseAdminRefundInput;
use Dutify\LandedCost\Plugin\UseApiRefundAmount;
use Magento\Framework\Locale\FormatInterface;
use Magento\Sales\Api\Data\CreditmemoCreationArgumentsInterface;
use Magento\Sales\Api\Data\CreditmemoInterface;
use Magento\Sales\Api\Data\InvoiceInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Controller\Adminhtml\Order\CreditmemoLoader;
use Magento\Sales\Model\Order\CreditmemoDocumentFactory;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class RefundPluginsTest extends TestCase
{
    #[TestWith([null, null])]
    #[TestWith([['qtys' => []], null])]
    #[TestWith([['base_dutify_refund' => ' '], null])]
    #[TestWith([['base_dutify_refund' => '0'], 0.0])]
    #[TestWith([['base_dutify_refund' => '1,234.50'], 1234.5])]
    public function testAdminFormAmount(?array $input, ?float $expected): void
    {
        $context = new RefundContext();
        $format = $this->createMock(FormatInterface::class);
        $format->method('getNumber')->willReturnCallback(static fn ($value) => (float)str_replace(',', '', $value));
        $loader = $this->getMockBuilder(CreditmemoLoader::class)
            ->disableOriginalConstructor()->onlyMethods([])->getMock();
        $loader->setData('creditmemo', $input);

        $result = (new UseAdminRefundInput($context, $format))->aroundLoad(
            $loader,
            function () use ($context, $expected) {
                $this->assertSame($expected, $context->getBaseAmount());
                $this->assertTrue($context->isRefundAllByDefault());

                return false;
            }
        );

        $this->assertFalse($result);
        $this->assertNull($context->getBaseAmount());
        $this->assertFalse($context->isRefundAllByDefault());
    }

    public function testApiAmountReachesTheTotalsAndArgumentsStayTheSame(): void
    {
        $context = new RefundContext();
        $plugin = new UseApiRefundAmount($context);
        $subject = $this->createMock(CreditmemoDocumentFactory::class);
        $creditmemo = $this->createMock(CreditmemoInterface::class);
        $arguments = $this->createMock(CreditmemoCreationArgumentsInterface::class);
        // The generated extension interface only exists inside a Magento installation.
        $arguments->method('getExtensionAttributes')->willReturn(null);
        $order = $this->createMock(OrderInterface::class);
        $invoice = $this->createMock(InvoiceInterface::class);

        $expect = fn ($source) => function (...$passed) use ($source, $arguments, $context, $creditmemo) {
            $this->assertSame([$source, ['item'], null, true, $arguments], $passed);
            $this->assertNull($context->getBaseAmount());
            $this->assertFalse($context->isRefundAllByDefault());

            return $creditmemo;
        };

        $this->assertSame(
            $creditmemo,
            $plugin->aroundCreateFromOrder($subject, $expect($order), $order, ['item'], null, true, $arguments)
        );
        $this->assertSame(
            $creditmemo,
            $plugin->aroundCreateFromInvoice($subject, $expect($invoice), $invoice, ['item'], null, true, $arguments)
        );
    }

    public function testContextIsRestoredAfterAnError(): void
    {
        $context = new RefundContext();
        try {
            $context->run(5.0, true, static fn () => throw new \RuntimeException('x'));
            $this->fail('The error must reach the caller');
        } catch (\RuntimeException) {
            $this->assertNull($context->getBaseAmount());
        }
    }
}
