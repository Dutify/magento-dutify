<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Model\Pdf;

use Magento\Sales\Model\Order\Pdf\Total\DefaultTotal;

/**
 * PDF line that uses the label the buyer saw at checkout.
 */
class DutyTotal extends DefaultTotal
{
    /**
     * @inheritdoc
     *
     * @return array<int, array<string, mixed>>
     */
    public function getTotalsForDisplay()
    {
        $totals = parent::getTotalsForDisplay();
        $labelField = str_replace('_amount', '_label', (string)$this->getData('source_field'));
        $label = (string)$this->getData('source')->getData($labelField);
        if ($label !== '') {
            $totals[0]['label'] = $label . ':';
        }

        return $totals;
    }
}
