<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Model\Order;

use Magento\Framework\Exception\LocalizedException;

/**
 * An order was refused because of its import duties. The message is written for the shopper.
 */
class DutiesException extends LocalizedException
{
}
