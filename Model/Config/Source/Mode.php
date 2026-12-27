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
 * Whether duties are charged at checkout or shown as an estimate.
 */
class Mode implements OptionSourceInterface
{
    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => Config::MODE_DDP, 'label' => __('Charge at checkout (DDP)')],
            ['value' => Config::MODE_DDU, 'label' => __('Show an estimate, buyer pays on delivery (DDU)')],
        ];
    }
}
