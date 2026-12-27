<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Block\Adminhtml\Sales;

use Magento\Backend\Block\Template;
use Magento\Sales\Model\Order\Item;

/**
 * Shows the HS code Dutify used below an order item.
 */
class ItemHsCode extends Template
{
    /**
     * @var string
     */
    protected $_template = 'Dutify_LandedCost::sales/item-hs-code.phtml';

    /**
     * HS codes of the item, or of its children when it is a bundle, by product name.
     *
     * @return array<int, array{name: string, code: string}>
     */
    public function getHsCodes(): array
    {
        // Magento sets the current item on the list block that this block is a child of.
        $item = $this->getParentBlock()->getData('item');
        if (!$item instanceof Item) {
            return [];
        }

        $code = (string)$item->getData('dutify_hs_code');
        if ($code !== '') {
            return [['name' => '', 'code' => $code]];
        }

        $codes = [];
        foreach ($item->getChildrenItems() as $child) {
            $code = (string)$child->getData('dutify_hs_code');
            if ($code !== '') {
                $codes[] = ['name' => (string)$child->getName(), 'code' => $code];
            }
        }

        return $codes;
    }
}
