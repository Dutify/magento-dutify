<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCostGraphQl\Model;

use Dutify\LandedCost\Model\Order\DutiesException;
use GraphQL\Error\ClientAware;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Query\Resolver\ContextInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\GraphQl\Helper\Error\ExceptionMessageFormatterInterface;

/**
 * Tells the shopper why duties stopped the order. Magento would otherwise report a server error.
 */
class DutiesExceptionFormatter implements ExceptionMessageFormatterInterface
{
    /**
     * @inheritdoc
     */
    public function getFormatted(
        LocalizedException $e,
        string $messagePrefix,
        Field $field,
        ContextInterface $context,
        ResolveInfo $info
    ): ?ClientAware {
        if (!$e instanceof DutiesException) {
            return null;
        }

        return new GraphQlInputException(__('%1: %2', $messagePrefix, $e->getMessage()), $e);
    }
}
