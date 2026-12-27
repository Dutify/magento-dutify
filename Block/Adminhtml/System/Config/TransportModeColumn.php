<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Block\Adminhtml\System\Config;

use Dutify\LandedCost\Model\Config\Source\TransportMode;
use Magento\Framework\View\Element\Context;

/**
 * Dropdown with the transport modes Dutify supports.
 */
class TransportModeColumn extends SelectColumn
{
    /**
     * @param Context $context
     * @param TransportMode $transportMode
     * @param array $data
     */
    public function __construct(
        Context $context,
        private readonly TransportMode $transportMode,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * @inheritdoc
     */
    protected function getSourceOptions(): array
    {
        return $this->transportMode->toOptionArray();
    }
}
