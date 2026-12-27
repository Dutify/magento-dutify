<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Transport modes supported by the Dutify API.
 */
class TransportMode implements OptionSourceInterface
{
    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => 'postal', 'label' => __('Postal')],
            ['value' => 'courier', 'label' => __('Courier')],
            ['value' => 'freight', 'label' => __('Freight')],
        ];
    }
}
