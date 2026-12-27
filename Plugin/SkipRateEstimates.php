<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Plugin;

use Dutify\LandedCost\Model\CartEstimateContext;
use Magento\Quote\Api\Data\AddressInterface;
use Magento\Quote\Api\Data\EstimateAddressInterface;
use Magento\Quote\Model\ShippingMethodManagement;

/**
 * Leaves duties out while Magento only lists shipping rates.
 *
 * It collects totals for that too, with the previously chosen method, and then throws them away.
 */
class SkipRateEstimates
{
    /**
     * @param CartEstimateContext $context
     */
    public function __construct(private readonly CartEstimateContext $context)
    {
    }

    /**
     * List rates for a full address.
     *
     * @param ShippingMethodManagement $subject
     * @param callable $proceed
     * @param int|string $cartId
     * @param AddressInterface $address
     * @return mixed
     */
    public function aroundEstimateByExtendedAddress(
        ShippingMethodManagement $subject,
        callable $proceed,
        $cartId,
        AddressInterface $address
    ) {
        return $this->context->runRatesOnly(static fn () => $proceed($cartId, $address));
    }

    /**
     * List rates for a country, region and postcode.
     *
     * @param ShippingMethodManagement $subject
     * @param callable $proceed
     * @param int|string $cartId
     * @param EstimateAddressInterface $address
     * @return mixed
     */
    public function aroundEstimateByAddress(
        ShippingMethodManagement $subject,
        callable $proceed,
        $cartId,
        EstimateAddressInterface $address
    ) {
        return $this->context->runRatesOnly(static fn () => $proceed($cartId, $address));
    }

    /**
     * List rates for a saved customer address.
     *
     * @param ShippingMethodManagement $subject
     * @param callable $proceed
     * @param int|string $cartId
     * @param int|string $addressId
     * @return mixed
     */
    public function aroundEstimateByAddressId(
        ShippingMethodManagement $subject,
        callable $proceed,
        $cartId,
        $addressId
    ) {
        return $this->context->runRatesOnly(static fn () => $proceed($cartId, $addressId));
    }
}
