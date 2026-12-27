<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Model\Order;

use Dutify\LandedCost\Model\Calculation\Result;
use Dutify\LandedCost\Model\Config;
use Dutify\LandedCost\Model\Total\Quote\LandedCost;
use Magento\Framework\Escaper;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Sales\Model\Order;

/**
 * Writes the order comment that explains the duties to the merchant.
 */
class CommentBuilder
{
    private const RESULT_URL = 'https://dutify.com/landed-cost-results/';

    /**
     * @param Json $json
     * @param Escaper $escaper
     */
    public function __construct(
        private readonly Json $json,
        private readonly Escaper $escaper
    ) {
    }

    /**
     * Comment as safe HTML, or null when Dutify was not involved in the order.
     *
     * @param Order $order
     * @return string|null
     */
    public function build(Order $order): ?string
    {
        $status = $order->getData('dutify_status');
        if (in_array($status, [LandedCost::STATUS_FAILED, LandedCost::STATUS_REJECTED], true)) {
            return $this->escape(
                (string)__(
                    'Dutify could not calculate import duties and taxes for this order, so none were charged. '
                    . 'The buyer may have to pay them on delivery.'
                )
            );
        }
        if ($status !== LandedCost::STATUS_CALCULATED) {
            return null;
        }

        $lines = [$this->getSummary($order)];
        $result = $this->getResult($order);
        if ($result !== null) {
            foreach ($this->getBreakdown($result) as $label => $amount) {
                if ($amount > 0) {
                    $lines[] = $label . ': ' . $this->format($order, $amount);
                }
            }
        }

        $html = implode('<br>', array_map([$this, 'escape'], $lines));
        $calculationId = (string)$order->getData('dutify_calculation_id');
        if ($calculationId !== '') {
            $html .= sprintf(
                '<br><a href="%s">%s</a>',
                $this->escaper->escapeUrl(self::RESULT_URL . rawurlencode($calculationId)),
                $this->escape((string)__('View the calculation in Dutify'))
            );
        }

        return $html;
    }

    /**
     * First line: what the buyer paid or still has to pay.
     *
     * @param Order $order
     * @return string
     */
    private function getSummary(Order $order): string
    {
        $amount = $this->format($order, (float)$order->getData('base_dutify_amount'));
        $label = (string)$order->getData('dutify_label');
        if ($order->getData('dutify_mode') === Config::MODE_DDU) {
            return (string)__(
                '%1: %2. This is an estimate that is not part of the order total. The buyer pays it on delivery.',
                $label,
                $amount
            );
        }

        $handling = (float)$order->getData('base_dutify_handling_amount');
        if ($handling > 0) {
            return (string)__(
                'Charged at checkout: %1 %2, %3 %4.',
                $label,
                $amount,
                (string)$order->getData('dutify_handling_label'),
                $this->format($order, $handling)
            );
        }

        return (string)__('Charged at checkout: %1 %2.', $label, $amount);
    }

    /**
     * Amounts returned by Dutify, before the store's settings decide which ones to charge.
     *
     * @param Result $result
     * @return array<string, float>
     */
    private function getBreakdown(Result $result): array
    {
        return [
            (string)__('Duty') => $result->duty,
            (string)__('Import tax') => $result->salesTax,
            (string)__('Additional taxes and charges') => $result->additionalTax,
            (string)__('Excise') => $result->excise,
            (string)__('Dutify handling fee') => $result->handling,
        ];
    }

    /**
     * Calculation saved with the order.
     *
     * @param Order $order
     * @return Result|null
     */
    private function getResult(Order $order): ?Result
    {
        try {
            return Result::fromArray($this->json->unserialize((string)$order->getData('dutify_breakdown')));
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    /**
     * Format a base currency amount without markup.
     *
     * @param Order $order
     * @param float $amount
     * @return string
     */
    private function format(Order $order, float $amount): string
    {
        return $order->getBaseCurrency()->formatTxt($amount);
    }

    /**
     * Escape text for the comment, which Magento shows as limited HTML.
     *
     * @param string $text
     * @return string
     */
    private function escape(string $text): string
    {
        return (string)$this->escaper->escapeHtml($text);
    }
}
