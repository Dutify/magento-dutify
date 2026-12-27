<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Block\Sales;

use Dutify\LandedCost\Model\Config;
use Magento\Framework\DataObject;
use Magento\Framework\View\Element\AbstractBlock;

/**
 * Adds the duties lines to the totals of an order, invoice or credit memo.
 *
 * Works as a child of Magento's totals blocks, in the storefront, in emails and in the admin.
 */
class Totals extends AbstractBlock
{
    /**
     * Called by the parent totals block after it has set up its own lines.
     *
     * @return $this
     */
    public function initTotals(): self
    {
        /** @var \Magento\Sales\Block\Order\Totals $parent */
        $parent = $this->getParentBlock();
        $source = $parent->getSource();
        if ($source->getData('dutify_mode') === Config::MODE_DDU) {
            $this->addEstimate($parent, $source);
        } elseif ($source->getData('dutify_mode') === Config::MODE_DDP) {
            $this->addCharge($parent, $source, 'dutify');
            $this->addCharge($parent, $source, 'dutify_handling');
        }

        return $this;
    }

    /**
     * Add a charged amount above the grand total.
     *
     * @param \Magento\Sales\Block\Order\Totals $parent
     * @param DataObject $source
     * @param string $code
     * @return void
     */
    private function addCharge(AbstractBlock $parent, DataObject $source, string $code): void
    {
        $value = (float)$source->getData($code . '_amount');
        if ($value <= 0) {
            return;
        }

        $parent->addTotalBefore(
            new DataObject([
                'code' => $code,
                'value' => $value,
                'base_value' => (float)$source->getData('base_' . $code . '_amount'),
                'label' => (string)$source->getData($code . '_label'),
            ]),
            'grand_total'
        );
    }

    /**
     * Add the DDU estimate below the grand total, where it cannot be mistaken for a charge.
     *
     * @param \Magento\Sales\Block\Order\Totals $parent
     * @param DataObject $source
     * @return void
     */
    private function addEstimate(AbstractBlock $parent, DataObject $source): void
    {
        $value = (float)$source->getData('dutify_amount');
        if ($value <= 0) {
            return;
        }

        $parent->addTotal(
            new DataObject([
                'code' => 'dutify_ddu',
                'value' => $value,
                'base_value' => (float)$source->getData('base_dutify_amount'),
                'label' => __('%1 - estimate, not included in the total', (string)$source->getData('dutify_label')),
                'area' => $this->getData('estimate_area'),
            ]),
            'last'
        );
    }
}
