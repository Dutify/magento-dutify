<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Model\Config\Source;

use Dutify\LandedCost\Model\Config;
use Magento\Framework\Data\OptionSourceInterface;

/**
 * What happens at checkout when Dutify cannot calculate duties.
 */
class FailureAction implements OptionSourceInterface
{
    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => Config::ON_FAILURE_ALLOW, 'label' => __('Allow the order without duties')],
            ['value' => Config::ON_FAILURE_BLOCK, 'label' => __('Do not allow the order')],
        ];
    }
}
