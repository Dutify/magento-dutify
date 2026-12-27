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
 * Saves the Dutify result with an order placed from a single-address quote.
 */
class CopyQuoteDataToOrder implements ObserverInterface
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
        if ($quote->isVirtual()) {
            return;
        }

        $this->copier->copy($quote, $quote->getShippingAddress(), $event->getData('order'));
    }
}
