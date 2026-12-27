<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Model\Order;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;

/**
 * Stops an order from charging duties that the shopper has not seen.
 *
 * Magento collects totals again in the request that places the order. If Dutify was down when the
 * checkout showed its total and is back by then, duties would be added without notice. The first
 * attempt is refused with the new amount in the message, and the next one goes through.
 */
class ChangedTotalGuard implements ResetAfterRequestInterface
{
    private const NOTICE_LIFETIME = 3600;

    /**
     * Quote addresses whose duties changed in this request.
     *
     * Kept here because the quote can be saved and loaded again before the order is placed.
     *
     * @var array<int, true>
     */
    private array $changedAddresses = [];

    /**
     * @param CacheInterface $cache General cache, because the Dutify cache type can be switched off
     * @param PriceCurrencyInterface $priceCurrency
     */
    public function __construct(
        private readonly CacheInterface $cache,
        private readonly PriceCurrencyInterface $priceCurrency
    ) {
    }

    /**
     * Remember that an address now has different duties than the shopper was last shown.
     *
     * @param Address $address
     * @return void
     */
    public function markChanged(Address $address): void
    {
        $addressId = (int)$address->getId();
        if ($addressId) {
            $this->changedAddresses[$addressId] = true;
        }
    }

    /**
     * Refuse the order once if its duties changed in this request.
     *
     * @param Quote $quote
     * @param Address $address
     * @return void
     * @throws DutiesException
     */
    public function check(Quote $quote, Address $address): void
    {
        $addressId = (int)$address->getId();
        $amount = (float)$address->getData('dutify_amount') + (float)$address->getData('dutify_handling_amount');
        if (!isset($this->changedAddresses[$addressId])) {
            return;
        }

        // Some checkouts, such as GraphQL, do not save the new totals when an order is refused.
        // The notice keeps them from being refused again for the same amount.
        $noticeKey = sprintf('dutify_changed_total_%d_%.2F', $addressId, $amount);
        if ($this->cache->load($noticeKey)) {
            return;
        }
        $this->cache->save('1', $noticeKey, [], self::NOTICE_LIFETIME);

        throw new DutiesException(__(
            'Your total has changed. It now includes %1 for import duties and taxes. '
            . 'Please review it and place your order again.',
            $this->priceCurrency->format(
                $amount,
                false,
                PriceCurrencyInterface::DEFAULT_PRECISION,
                $quote->getStore(),
                $quote->getQuoteCurrencyCode()
            )
        ));
    }

    /**
     * @inheritdoc
     */
    public function _resetState(): void
    {
        $this->changedAddresses = [];
    }
}
