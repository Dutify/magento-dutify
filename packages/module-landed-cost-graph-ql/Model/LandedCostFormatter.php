<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCostGraphQl\Model;

use Dutify\LandedCost\Model\Config;
use Magento\Framework\DataObject;

/**
 * Turns the Dutify values saved on a quote address or an order into the GraphQL type.
 */
class LandedCostFormatter
{
    /**
     * Format the values, or return null when no duties are shown to the buyer.
     *
     * @param DataObject $source
     * @param string $currencyCode
     * @return array<string, mixed>|null
     */
    public function format(DataObject $source, string $currencyCode): ?array
    {
        $mode = $source->getData('dutify_mode');
        $amount = (float)$source->getData('dutify_amount');
        $handling = $mode === Config::MODE_DDP ? (float)$source->getData('dutify_handling_amount') : 0.0;
        if (!in_array($mode, [Config::MODE_DDP, Config::MODE_DDU], true) || ($amount <= 0 && $handling <= 0)) {
            return null;
        }

        return [
            'label' => (string)$source->getData('dutify_label'),
            'amount' => ['value' => $amount, 'currency' => $currencyCode],
            'mode' => strtoupper($mode),
            'handling_fee' => $handling <= 0 ? null : [
                'label' => (string)$source->getData('dutify_handling_label'),
                'amount' => ['value' => $handling, 'currency' => $currencyCode],
            ],
        ];
    }
}
