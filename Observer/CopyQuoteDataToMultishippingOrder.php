<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Observer;

use Dutify\LandedCost\Model\Order\QuoteDataCopier;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Exception\LocalizedException;

/**
 * Saves the Dutify result with each order of a multishipping checkout.
 */
class CopyQuoteDataToMultishippingOrder implements ObserverInterface
{
    /**
     * @param QuoteDataCopier $copier
     */
    public function __construct(private readonly QuoteDataCopier $copier)
    {
    }

    /**
     * @inheritdoc
     *
     * @throws LocalizedException
     */
    public function execute(Observer $observer)
    {
        $event = $observer->getEvent();
        $quote = $event->getData('quote');
        $address = $event->getData('address');
        if ($quote->isVirtual() || $address->getAddressType() !== $address::ADDRESS_TYPE_SHIPPING) {
            return;
        }

        $this->copier->copy($quote, $address, $event->getData('order'));
    }
}
