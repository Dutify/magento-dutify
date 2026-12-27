<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Model\Order;

use Dutify\LandedCost\Model\Config;
use Dutify\LandedCost\Model\Total\Quote\LandedCost;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Quote\Model\Quote\Address\Item as AddressItem;
use Magento\Quote\Model\Quote\Item\AbstractItem;
use Magento\Sales\Model\Order;

/**
 * Carries the Dutify result from a quote address to the order created from it.
 */
class QuoteDataCopier
{
    private const FIELDS = [
        'dutify_amount',
        'base_dutify_amount',
        'dutify_handling_amount',
        'base_dutify_handling_amount',
        'dutify_mode',
        'dutify_label',
        'dutify_handling_label',
        'dutify_status',
        'dutify_calculation_id',
        'dutify_request_hash',
        'dutify_breakdown',
    ];

    /**
     * @param Config $config
     * @param ChangedTotalGuard $changedTotalGuard
     */
    public function __construct(
        private readonly Config $config,
        private readonly ChangedTotalGuard $changedTotalGuard
    ) {
    }

    /**
     * Copy the values. Refuses the order when required duties are missing or the shopper has not seen them.
     *
     * @param Quote $quote
     * @param Address $address
     * @param Order $order
     * @return void
     * @throws LocalizedException
     */
    public function copy(Quote $quote, Address $address, Order $order): void
    {
        $status = $address->getData('dutify_status');
        if (in_array($status, [LandedCost::STATUS_FAILED, LandedCost::STATUS_REJECTED], true)
            && $this->config->isCheckoutBlockedOnFailure((int)$quote->getStoreId())
        ) {
            throw new DutiesException(
                $status === LandedCost::STATUS_FAILED
                    ? __(
                        'We could not calculate import duties and taxes for this address. '
                        . 'Please try again in a minute.'
                    )
                    : __(
                        'We cannot take this order online, because import duties and taxes are not available '
                        . 'for this address. Please contact us.'
                    )
            );
        }

        $this->changedTotalGuard->check($quote, $address);

        foreach (self::FIELDS as $field) {
            // The hash and breakdown of an older calculation can outlive it on the address.
            $order->setData($field, $status === null ? null : $address->getData($field));
        }
        if ($status !== LandedCost::STATUS_CALCULATED) {
            $order->setData('dutify_request_hash', null);
            $order->setData('dutify_breakdown', null);

            return;
        }

        $hsCodes = [];
        /** @var AbstractItem[] $items Quote items, or address items in a multishipping checkout */
        $items = $address->getAllItems();
        foreach ($items as $item) {
            $quoteItemId = $item instanceof AddressItem ? $item->getQuoteItemId() : $item->getId();
            $hsCodes[(int)$quoteItemId] = $item->getData('dutify_hs_code');
        }
        foreach ($order->getAllItems() as $orderItem) {
            $orderItem->setData('dutify_hs_code', $hsCodes[(int)$orderItem->getQuoteItemId()] ?? null);
        }
    }
}
