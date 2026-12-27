<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Model\Total\Creditmemo;

use Dutify\LandedCost\Model\Config;
use Dutify\LandedCost\Model\Order\DutyBalance;
use Dutify\LandedCost\Model\Order\RefundAmount;
use Dutify\LandedCost\Model\Order\RefundContext;
use Magento\Sales\Model\Order\Creditmemo;
use Magento\Sales\Model\Order\Creditmemo\Total\AbstractTotal;

/**
 * Refunds invoiced duties and the handling fee.
 *
 * Without a requested amount, the admin form offers everything that is left. Everywhere else, such
 * as the API, nobody sees that amount before the money moves. There, duties are only refunded when
 * the credit memo covers every remaining item, so goodwill and partial refunds stay as requested.
 */
class LandedCost extends AbstractTotal
{
    /**
     * @param RefundAmount $refundAmount
     * @param RefundContext $refundContext
     * @param array $data
     */
    public function __construct(
        private readonly RefundAmount $refundAmount,
        private readonly RefundContext $refundContext,
        array $data = []
    ) {
        parent::__construct($data);
    }

    /**
     * @inheritdoc
     */
    public function collect(Creditmemo $creditmemo)
    {
        if ($creditmemo->getOrder()->getData('dutify_mode') !== Config::MODE_DDP) {
            return $this;
        }

        foreach (DutyBalance::FIELDS as $field) {
            $creditmemo->setData($field, 0);
        }

        $amount = $this->refundContext->getBaseAmount();
        if ($amount === null
            && !$this->refundContext->isRefundAllByDefault()
            && !$this->coversAllRemainingItems($creditmemo)
        ) {
            $amount = 0.0;
        }
        $this->refundAmount->apply($creditmemo, $amount);

        return $this;
    }

    /**
     * Whether the credit memo refunds every item that can still be refunded.
     *
     * @param Creditmemo $creditmemo
     * @return bool
     */
    private function coversAllRemainingItems(Creditmemo $creditmemo): bool
    {
        $refunded = [];
        foreach ($creditmemo->getAllItems() as $item) {
            $refunded[(int)$item->getOrderItemId()] = (float)$item->getQty();
        }

        $remaining = [];
        $invoice = $creditmemo->getInvoice();
        if ($invoice) {
            foreach ($invoice->getAllItems() as $item) {
                $orderItem = $item->getOrderItem();
                $remaining[] = [$orderItem, min((float)$item->getQty(), (float)$orderItem->getQtyToRefund())];
            }
        } else {
            foreach ($creditmemo->getOrder()->getAllItems() as $orderItem) {
                $remaining[] = [$orderItem, (float)$orderItem->getQtyToRefund()];
            }
        }

        $hasItems = false;
        foreach ($remaining as [$orderItem, $quantity]) {
            if ($orderItem->isDummy() || $quantity <= 0) {
                continue;
            }
            if (($refunded[(int)$orderItem->getId()] ?? 0.0) < $quantity - 0.0001) {
                return false;
            }
            $hasItems = true;
        }

        return $hasItems;
    }
}
