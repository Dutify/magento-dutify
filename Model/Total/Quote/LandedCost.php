<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Model\Total\Quote;

use Dutify\LandedCost\Model\Calculation\Calculator;
use Dutify\LandedCost\Model\Calculation\Request;
use Dutify\LandedCost\Model\Calculation\RequestBuilder;
use Dutify\LandedCost\Model\Calculation\Result;
use Dutify\LandedCost\Model\Calculation\UnavailableException;
use Dutify\LandedCost\Model\CartEstimateContext;
use Dutify\LandedCost\Model\Config;
use Dutify\LandedCost\Model\Order\ChangedTotalGuard;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Quote\Api\Data\ShippingAssignmentInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Quote\Model\Quote\Address\Item as AddressItem;
use Magento\Quote\Model\Quote\Address\Total;
use Magento\Quote\Model\Quote\Address\Total\AbstractTotal;
use Magento\Quote\Model\Quote\Item\AbstractItem;

/**
 * Adds import duties and taxes to each shipping address.
 *
 * In DDP mode the amounts are part of the grand total. In DDU mode they are only stored, so that
 * they can be shown as an estimate.
 */
class LandedCost extends AbstractTotal
{
    public const CODE = 'dutify';
    public const CODE_HANDLING = 'dutify_handling';
    public const CODE_DDU = 'dutify_ddu';

    public const STATUS_CALCULATED = 'calculated';
    public const STATUS_FAILED = 'failed';
    public const STATUS_REJECTED = 'rejected';

    /**
     * @param Config $config
     * @param RequestBuilder $requestBuilder
     * @param Calculator $calculator
     * @param PriceCurrencyInterface $priceCurrency
     * @param CartEstimateContext $cartEstimateContext
     * @param Json $json
     * @param ChangedTotalGuard $changedTotalGuard
     */
    public function __construct(
        private readonly Config $config,
        private readonly RequestBuilder $requestBuilder,
        private readonly Calculator $calculator,
        private readonly PriceCurrencyInterface $priceCurrency,
        private readonly CartEstimateContext $cartEstimateContext,
        private readonly Json $json,
        private readonly ChangedTotalGuard $changedTotalGuard
    ) {
        $this->setCode(self::CODE);
    }

    /**
     * @inheritdoc
     */
    public function collect(Quote $quote, ShippingAssignmentInterface $shippingAssignment, Total $total)
    {
        parent::collect($quote, $shippingAssignment, $total);
        $this->reset($total);

        /** @var Address $address */
        $address = $shippingAssignment->getShipping()->getAddress();
        /** @var AbstractItem[] $items */
        $items = $shippingAssignment->getItems() ?: [];
        if (!$this->isApplicable($quote, $address, $items)) {
            return $this;
        }

        $storeId = (int)$quote->getStoreId();
        // Like item prices, the shipping cost is what the shopper pays after discounts.
        $shippingCost = max(
            0.0,
            (float)$total->getBaseShippingAmount() - (float)$total->getBaseShippingDiscountAmount()
        );
        $request = $this->requestBuilder->build($quote, $address, $items, $shippingCost);
        if ($request === null) {
            return $this;
        }

        try {
            $result = $this->calculator->calculate(
                $request,
                $storeId,
                $address->getData('dutify_request_hash'),
                $address->getData('dutify_breakdown')
            );
        } catch (UnavailableException $e) {
            $total->setData('dutify_status', $e->temporary ? self::STATUS_FAILED : self::STATUS_REJECTED);

            return $this;
        }

        $total->setData('dutify_status', self::STATUS_CALCULATED);
        $total->setData('dutify_calculation_id', $result->calculationId);
        $total->setData('dutify_request_hash', $this->calculator->getHash($request, $storeId));
        $total->setData('dutify_breakdown', $this->json->serialize($result->toArray()));
        $this->applyAmounts($quote, $total, $result);
        if ($this->isUnannouncedIncrease($address, $total)) {
            $this->changedTotalGuard->markChanged($address);
        }
        $this->applyHsCodes($quote, $request, $result);

        return $this;
    }

    /**
     * @inheritdoc
     */
    public function fetch(Quote $quote, Total $total)
    {
        $amount = (float)$total->getData('dutify_amount');
        $handling = (float)$total->getData('dutify_handling_amount');
        $mode = $total->getData('dutify_mode');
        $label = (string)$total->getData('dutify_label');
        $lines = [];

        // Titles must be phrases: the REST API drops plain strings.
        if ($mode === Config::MODE_DDU && $amount > 0) {
            $lines[] = [
                'code' => self::CODE_DDU,
                'title' => __($label),
                'value' => $amount,
                // Shown below the grand total, because the estimate is not part of it.
                'area' => 'footer',
            ];
        }
        if ($mode === Config::MODE_DDP && $amount > 0) {
            $lines[] = ['code' => self::CODE, 'title' => __($label), 'value' => $amount];
        }
        if ($mode === Config::MODE_DDP && $handling > 0) {
            $lines[] = [
                'code' => self::CODE_HANDLING,
                'title' => __((string)$total->getData('dutify_handling_label')),
                'value' => $handling,
            ];
        }

        return $lines;
    }

    /**
     * Whether duties apply to this address at all.
     *
     * @param Quote $quote
     * @param Address $address
     * @param AbstractItem[] $items
     * @return bool
     */
    private function isApplicable(Quote $quote, Address $address, array $items): bool
    {
        $storeId = (int)$quote->getStoreId();
        if ($items === []
            || $address->getAddressType() !== Address::ADDRESS_TYPE_SHIPPING
            || !$this->config->isActive($storeId)
        ) {
            return false;
        }

        if ($this->cartEstimateContext->isRatesOnly()
            || (!$this->config->isCalculatedOnCart($storeId) && !$this->isCheckoutAddress($address))
        ) {
            return false;
        }

        $destination = strtoupper((string)$address->getCountryId());
        $origin = $this->config->getShipFromCountry($storeId);

        return $destination !== ''
            && $origin !== ''
            && $destination !== $origin
            && !$this->config->isWithinEu($origin, $destination, $storeId)
            && $this->config->isDestinationAllowed($destination, $storeId);
    }

    /**
     * Whether the address has everything a final calculation needs.
     *
     * Waiting for the shipping method avoids paying for one calculation without the shipping cost
     * and then another one with it. The cart page saves its estimate on the same address, with a
     * method but without a street.
     *
     * @param Address $address
     * @return bool
     */
    private function isCheckoutAddress(Address $address): bool
    {
        $method = (string)$address->getShippingMethod();

        return !$this->cartEstimateContext->isActive()
            && $method !== ''
            && $address->getShippingRateByCode($method)
            && trim((string)$address->getStreetFull()) !== '';
    }

    /**
     * Whether the shopper would now pay more duties than the checkout last showed.
     *
     * That happens when Dutify recovers from an outage, when rates change, or when the merchant
     * changes a setting. An address without a status has not shown any duties result yet.
     *
     * @param Address $address Holds the values the shopper was last shown
     * @param Total $total
     * @return bool
     */
    private function isUnannouncedIncrease(Address $address, Total $total): bool
    {
        if ($address->getData('dutify_status') === null || $total->getData('dutify_mode') !== Config::MODE_DDP) {
            return false;
        }

        $before = $address->getData('dutify_mode') !== Config::MODE_DDP ? 0.0
            : (float)$address->getData('base_dutify_amount')
                + (float)$address->getData('base_dutify_handling_amount');
        $after = (float)$total->getData('base_dutify_amount')
            + (float)$total->getData('base_dutify_handling_amount');

        return $after - $before > 0.005;
    }

    /**
     * Clear the amounts left on the address by an earlier calculation.
     *
     * The request hash and breakdown stay, so that an unchanged request can reuse them.
     *
     * @param Total $total
     * @return void
     */
    private function reset(Total $total): void
    {
        foreach ([self::CODE, self::CODE_HANDLING] as $code) {
            $total->setTotalAmount($code, 0);
            $total->setBaseTotalAmount($code, 0);
        }
        foreach (['dutify_status', 'dutify_mode', 'dutify_label', 'dutify_handling_label'] as $field) {
            $total->setData($field, null);
        }
        $total->setData('dutify_calculation_id', null);
    }

    /**
     * Apply the merchant's settings to the result and store the amounts.
     *
     * @param Quote $quote
     * @param Total $total
     * @param Result $result
     * @return void
     */
    private function applyAmounts(Quote $quote, Total $total, Result $result): void
    {
        $storeId = (int)$quote->getStoreId();
        $amount = ($this->config->isDutyIncluded($storeId) ? $result->duty : 0.0)
            + ($this->config->isSalesTaxIncluded($storeId) ? $result->salesTax : 0.0)
            + ($this->config->isAdditionalTaxIncluded($storeId) ? $result->additionalTax : 0.0)
            + ($this->config->isExciseIncluded($storeId) ? $result->excise : 0.0);

        if ($this->config->isDdu($storeId)) {
            // Set as plain data: only setTotalAmount() values are added to the grand total.
            $total->setData('dutify_mode', Config::MODE_DDU);
            $total->setData('dutify_label', $this->config->getDduLabel($storeId));
            $total->setData('dutify_amount', $this->convert($amount, $quote));
            $total->setData('base_dutify_amount', $this->priceCurrency->round($amount));

            return;
        }

        $handlingLabel = $this->config->getHandlingLabel($storeId);
        $handling = $result->handling;
        if ($handlingLabel === '') {
            $amount += $handling;
            $handling = 0.0;
        }

        $total->setData('dutify_mode', Config::MODE_DDP);
        $total->setData('dutify_label', $this->config->getDutyLabel($storeId));
        $total->setData('dutify_handling_label', $handlingLabel ?: null);
        $total->setTotalAmount(self::CODE, $this->convert($amount, $quote));
        $total->setBaseTotalAmount(self::CODE, $this->priceCurrency->round($amount));
        $total->setTotalAmount(self::CODE_HANDLING, $this->convert($handling, $quote));
        $total->setBaseTotalAmount(self::CODE_HANDLING, $this->priceCurrency->round($handling));
    }

    /**
     * Convert a base currency amount to the store's current currency, like Magento's other totals.
     *
     * The currency saved on the quote is only updated after the totals are collected, so it is still
     * the old one when the shopper has just switched currency.
     *
     * @param float $amount
     * @param Quote $quote
     * @return float
     */
    private function convert(float $amount, Quote $quote): float
    {
        return (float)$this->priceCurrency->round(
            $this->priceCurrency->convert($amount, $quote->getStore())
        );
    }

    /**
     * Keep the HS code Dutify used on each quote item.
     *
     * @param Quote $quote
     * @param Request $request
     * @param Result $result
     * @return void
     */
    private function applyHsCodes(Quote $quote, Request $request, Result $result): void
    {
        foreach ($request->items as $position => $item) {
            $hsCode = $result->hsCodes[$position] ?? null;
            // The code depends on the destination, so multishipping needs one for each address item.
            $item->setData('dutify_hs_code', $hsCode);
            if ($item instanceof AddressItem) {
                $quoteItem = $quote->getItemById($item->getQuoteItemId());
                if ($quoteItem) {
                    $quoteItem->setData('dutify_hs_code', $hsCode);
                }
            }
        }
    }
}
