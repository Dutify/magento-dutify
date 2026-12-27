<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Model\Order;

use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Creditmemo;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\ResourceModel\Order\Creditmemo\CollectionFactory as CreditmemoCollectionFactory;
use Magento\Sales\Model\ResourceModel\Order\Invoice\CollectionFactory as InvoiceCollectionFactory;

/**
 * Works out how much of an order's duties and handling fee is invoiced and refunded.
 *
 * The saved documents are the source of truth, so cancelled ones simply do not count.
 */
class DutyBalance
{
    public const FIELDS = [
        'dutify_amount',
        'base_dutify_amount',
        'dutify_handling_amount',
        'base_dutify_handling_amount',
    ];

    /**
     * @param InvoiceCollectionFactory $invoiceCollectionFactory
     * @param CreditmemoCollectionFactory $creditmemoCollectionFactory
     */
    public function __construct(
        private readonly InvoiceCollectionFactory $invoiceCollectionFactory,
        private readonly CreditmemoCollectionFactory $creditmemoCollectionFactory
    ) {
    }

    /**
     * Whether an invoice that is not cancelled already carries the duties.
     *
     * @param Order $order
     * @return bool
     */
    public function isInvoiced(Order $order): bool
    {
        $invoiced = $this->sumInvoices($order, ['neq' => Invoice::STATE_CANCELED]);

        return $invoiced['base_dutify_amount'] > 0 || $invoiced['base_dutify_handling_amount'] > 0;
    }

    /**
     * Amounts that were paid and not refunded yet, by field name.
     *
     * @param Order $order
     * @param Invoice|null $invoice Limit the refund to what this invoice charged
     * @return array<string, float>
     */
    public function getRefundable(Order $order, ?Invoice $invoice = null): array
    {
        $refundable = $this->sumInvoices($order, ['eq' => Invoice::STATE_PAID]);
        if ($refundable['base_dutify_amount'] <= 0 && $refundable['base_dutify_handling_amount'] <= 0) {
            return $refundable;
        }

        $creditmemos = $this->creditmemoCollectionFactory->create()
            ->setOrderFilter($order)
            ->addFieldToFilter('state', ['neq' => Creditmemo::STATE_CANCELED]);
        $refunded = $this->sum($creditmemos);

        foreach (self::FIELDS as $field) {
            $amount = max(0.0, round($refundable[$field] - $refunded[$field], 4));
            $refundable[$field] = $invoice === null ? $amount : min($amount, (float)$invoice->getData($field));
        }

        return $refundable;
    }

    /**
     * Total of the order's invoices in the given states.
     *
     * @param Order $order
     * @param array<string,int> $stateCondition
     * @return array<string, float>
     */
    private function sumInvoices(Order $order, array $stateCondition): array
    {
        if (!$order->getId()) {
            return array_fill_keys(self::FIELDS, 0.0);
        }

        $invoices = $this->invoiceCollectionFactory->create()
            ->setOrderFilter($order)
            ->addFieldToFilter('state', $stateCondition);

        return $this->sum($invoices);
    }

    /**
     * Add up the Dutify amounts of some documents.
     *
     * @param iterable<\Magento\Framework\DataObject> $documents
     * @return array<string, float>
     */
    private function sum(iterable $documents): array
    {
        $totals = array_fill_keys(self::FIELDS, 0.0);
        foreach ($documents as $document) {
            foreach (self::FIELDS as $field) {
                $totals[$field] += (float)$document->getData($field);
            }
        }

        return $totals;
    }
}
