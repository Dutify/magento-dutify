<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Plugin;

use Dutify\LandedCost\Model\Order\RefundContext;
use Magento\Sales\Api\Data\CreditmemoCommentCreationInterface;
use Magento\Sales\Api\Data\CreditmemoCreationArgumentsInterface;
use Magento\Sales\Api\Data\CreditmemoInterface;
use Magento\Sales\Api\Data\InvoiceInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Model\Order\CreditmemoDocumentFactory;

/**
 * Uses the base_dutify_refund extension attribute of the refund API.
 */
class UseApiRefundAmount
{
    /**
     * @param RefundContext $context
     */
    public function __construct(private readonly RefundContext $context)
    {
    }

    /**
     * Refund an order.
     *
     * @param CreditmemoDocumentFactory $subject
     * @param callable $proceed
     * @param OrderInterface $order
     * @param array $items
     * @param CreditmemoCommentCreationInterface|null $comment
     * @param bool|null $appendComment
     * @param CreditmemoCreationArgumentsInterface|null $arguments
     * @return CreditmemoInterface
     */
    public function aroundCreateFromOrder(
        CreditmemoDocumentFactory $subject,
        callable $proceed,
        OrderInterface $order,
        array $items = [],
        ?CreditmemoCommentCreationInterface $comment = null,
        $appendComment = false,
        ?CreditmemoCreationArgumentsInterface $arguments = null
    ): CreditmemoInterface {
        return $this->run($arguments, static fn () => $proceed($order, $items, $comment, $appendComment, $arguments));
    }

    /**
     * Refund an invoice.
     *
     * @param CreditmemoDocumentFactory $subject
     * @param callable $proceed
     * @param InvoiceInterface $invoice
     * @param array $items
     * @param CreditmemoCommentCreationInterface|null $comment
     * @param bool|null $appendComment
     * @param CreditmemoCreationArgumentsInterface|null $arguments
     * @return CreditmemoInterface
     */
    public function aroundCreateFromInvoice(
        CreditmemoDocumentFactory $subject,
        callable $proceed,
        InvoiceInterface $invoice,
        array $items = [],
        ?CreditmemoCommentCreationInterface $comment = null,
        $appendComment = false,
        ?CreditmemoCreationArgumentsInterface $arguments = null
    ): CreditmemoInterface {
        return $this->run($arguments, static fn () => $proceed($invoice, $items, $comment, $appendComment, $arguments));
    }

    /**
     * Create the credit memo with the requested amount.
     *
     * @param CreditmemoCreationArgumentsInterface|null $arguments
     * @param callable $callback
     * @return CreditmemoInterface
     */
    private function run(?CreditmemoCreationArgumentsInterface $arguments, callable $callback): CreditmemoInterface
    {
        $amount = $arguments?->getExtensionAttributes()?->getBaseDutifyRefund();

        return $this->context->run($amount === null ? null : (float)$amount, false, $callback);
    }
}
