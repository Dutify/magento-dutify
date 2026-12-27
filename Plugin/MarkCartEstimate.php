<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Plugin;

use Dutify\LandedCost\Model\CartEstimateContext;
use Magento\Checkout\Api\Data\TotalsInformationInterface;
use Magento\Checkout\Api\TotalsInformationManagementInterface as TotalsInformationManagement;
use Magento\Quote\Api\Data\TotalsInterface;

/**
 * Marks totals requested by the cart page, which calls this service for its shipping estimate.
 */
class MarkCartEstimate
{
    /**
     * @param CartEstimateContext $context
     */
    public function __construct(private readonly CartEstimateContext $context)
    {
    }

    /**
     * Collect the totals as a cart page estimate.
     *
     * @param TotalsInformationManagement $subject
     * @param callable $proceed
     * @param int|string $cartId
     * @param TotalsInformationInterface $addressInformation
     * @return TotalsInterface
     */
    public function aroundCalculate(
        TotalsInformationManagement $subject,
        callable $proceed,
        $cartId,
        TotalsInformationInterface $addressInformation
    ): TotalsInterface {
        return $this->context->run(static fn () => $proceed($cartId, $addressInformation));
    }
}
