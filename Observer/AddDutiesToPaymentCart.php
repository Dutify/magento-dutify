<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Observer;

use Dutify\LandedCost\Model\Config;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

/**
 * Adds duties to the line items sent to PayPal.
 *
 * PayPal drops the whole item list when the lines do not add up to the grand total.
 */
class AddDutiesToPaymentCart implements ObserverInterface
{
    /**
     * @inheritdoc
     */
    public function execute(Observer $observer)
    {
        /** @var \Magento\Payment\Model\Cart $cart */
        $cart = $observer->getEvent()->getData('cart');
        /** @var \Magento\Framework\DataObject $source */
        // Despite its name, this is what holds the totals: the address of a quote, or the order.
        $source = $cart->getSalesModel()->getTaxContainer();
        if ($source->getData('dutify_mode') !== Config::MODE_DDP) {
            return;
        }

        $lines = [
            'dutify_label' => (float)$source->getData('base_dutify_amount'),
            'dutify_handling_label' => (float)$source->getData('base_dutify_handling_amount'),
        ];
        foreach ($lines as $labelField => $amount) {
            if ($amount > 0) {
                $cart->addCustomItem((string)$source->getData($labelField), 1, $amount);
            }
        }
    }
}
