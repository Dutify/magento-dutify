<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Model\Total\Invoice;

use Dutify\LandedCost\Model\Config;
use Dutify\LandedCost\Model\Order\DutyBalance;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Order\Invoice\Total\AbstractTotal;

/**
 * Charges all duties and the handling fee on the first invoice, the way Magento charges shipping.
 */
class LandedCost extends AbstractTotal
{
    /**
     * @param DutyBalance $dutyBalance
     * @param array $data
     */
    public function __construct(private readonly DutyBalance $dutyBalance, array $data = [])
    {
        parent::__construct($data);
    }

    /**
     * @inheritdoc
     */
    public function collect(Invoice $invoice)
    {
        $order = $invoice->getOrder();
        $baseTotal = (float)$order->getData('base_dutify_amount')
            + (float)$order->getData('base_dutify_handling_amount');

        // DDU amounts are only an estimate and are paid to the carrier, so they are never invoiced.
        if ($order->getData('dutify_mode') !== Config::MODE_DDP
            || $baseTotal <= 0
            || $this->dutyBalance->isInvoiced($order)
        ) {
            return $this;
        }

        foreach (DutyBalance::FIELDS as $field) {
            $invoice->setData($field, (float)$order->getData($field));
        }
        foreach (['dutify_mode', 'dutify_label', 'dutify_handling_label'] as $field) {
            $invoice->setData($field, $order->getData($field));
        }

        $invoice->setGrandTotal(
            $invoice->getGrandTotal()
            + (float)$order->getData('dutify_amount')
            + (float)$order->getData('dutify_handling_amount')
        );
        $invoice->setBaseGrandTotal($invoice->getBaseGrandTotal() + $baseTotal);

        return $this;
    }
}
