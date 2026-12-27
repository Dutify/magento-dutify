<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Block\Adminhtml\System\Config;

use Magento\Framework\View\Element\Context;
use Magento\Shipping\Model\Config as ShippingConfig;

/**
 * Dropdown with every installed shipping carrier.
 */
class CarrierColumn extends SelectColumn
{
    /**
     * @param Context $context
     * @param ShippingConfig $shippingConfig
     * @param array $data
     */
    public function __construct(
        Context $context,
        private readonly ShippingConfig $shippingConfig,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * @inheritdoc
     */
    protected function getSourceOptions(): array
    {
        $options = [];
        foreach (array_keys($this->shippingConfig->getAllCarriers()) as $code) {
            $title = (string)$this->_scopeConfig->getValue('carriers/' . $code . '/title');
            $options[] = [
                'value' => (string)$code,
                'label' => $title === '' ? (string)$code : sprintf('%s (%s)', $title, $code),
            ];
        }

        return $options;
    }
}
