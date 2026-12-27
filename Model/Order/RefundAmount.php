<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Model\Order;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Sales\Model\Order\Creditmemo;

/**
 * Sets how much of the duties and handling fee a credit memo refunds.
 */
class RefundAmount
{
    /**
     * @param DutyBalance $dutyBalance
     * @param PriceCurrencyInterface $priceCurrency
     */
    public function __construct(
        private readonly DutyBalance $dutyBalance,
        private readonly PriceCurrencyInterface $priceCurrency
    ) {
    }

    /**
     * Put the refund on the credit memo and adjust its grand totals by the difference.
     *
     * Duties and the handling fee share one amount, because the merchant decides on a single refund
     * and a store that folds the fee into the duties line has no separate fee to show. Duties are
     * refunded first and the handling fee last, so a merchant who keeps the fee only has to lower
     * the amount by that fee.
     *
     * @param Creditmemo $creditmemo
     * @param float|null $baseAmount Amount in base currency, or null for everything that is left
     * @return void
     * @throws LocalizedException When the amount is negative or more than what is left
     */
    public function apply(Creditmemo $creditmemo, ?float $baseAmount = null): void
    {
        $order = $creditmemo->getOrder();
        $left = $this->dutyBalance->getRefundable($order, $creditmemo->getInvoice() ?: null);
        $baseLeft = round($left['base_dutify_amount'] + $left['base_dutify_handling_amount'], 4);

        if ($baseAmount === null) {
            $baseAmount = $baseLeft;
        }
        $baseAmount = (float)$this->priceCurrency->round($baseAmount);
        if ($baseAmount < 0) {
            throw new LocalizedException(__('The duties and taxes refund cannot be negative.'));
        }
        if ($baseAmount > $baseLeft + 0.0001) {
            throw new LocalizedException(
                __(
                    'Maximum duties and taxes amount allowed to refund is: %1',
                    $order->getBaseCurrency()->formatTxt($baseLeft)
                )
            );
        }

        $baseDuty = min($baseAmount, $left['base_dutify_amount']);
        $baseHandling = round($baseAmount - $baseDuty, 4);
        $amounts = [
            'base_dutify_amount' => $baseDuty,
            'dutify_amount' => $this->toOrderCurrency(
                $baseDuty,
                $left['base_dutify_amount'],
                $left['dutify_amount']
            ),
            'base_dutify_handling_amount' => $baseHandling,
            'dutify_handling_amount' => $this->toOrderCurrency(
                $baseHandling,
                $left['base_dutify_handling_amount'],
                $left['dutify_handling_amount']
            ),
        ];

        $change = $amounts['dutify_amount'] + $amounts['dutify_handling_amount']
            - (float)$creditmemo->getData('dutify_amount')
            - (float)$creditmemo->getData('dutify_handling_amount');
        $baseChange = $baseAmount
            - (float)$creditmemo->getData('base_dutify_amount')
            - (float)$creditmemo->getData('base_dutify_handling_amount');

        $creditmemo->addData($amounts);
        foreach (['dutify_mode', 'dutify_label', 'dutify_handling_label'] as $field) {
            $creditmemo->setData($field, $order->getData($field));
        }
        $creditmemo->setGrandTotal(round($creditmemo->getGrandTotal() + $change, 4));
        $creditmemo->setBaseGrandTotal(round($creditmemo->getBaseGrandTotal() + $baseChange, 4));
    }

    /**
     * Convert at the order's own rate, so that partial refunds always add up to the charged amount.
     *
     * @param float $baseAmount
     * @param float $baseLeft
     * @param float $left
     * @return float
     */
    private function toOrderCurrency(float $baseAmount, float $baseLeft, float $left): float
    {
        if ($baseLeft <= 0 || $baseAmount >= $baseLeft) {
            return $baseLeft <= 0 ? 0.0 : $left;
        }

        return (float)$this->priceCurrency->round($baseAmount / $baseLeft * $left);
    }
}
