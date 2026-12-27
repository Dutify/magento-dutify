<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCostGraphQl\Model\Resolver;

use Dutify\LandedCostGraphQl\Model\LandedCostFormatter;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Sales\Model\Order;

/**
 * Import duties and taxes of a placed order.
 */
class OrderLandedCost implements ResolverInterface
{
    /**
     * @param LandedCostFormatter $formatter
     */
    public function __construct(private readonly LandedCostFormatter $formatter)
    {
    }

    /**
     * @inheritdoc
     *
     * @throws LocalizedException
     */
    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null)
    {
        $order = $value['model'] ?? null;
        if (!$order instanceof Order) {
            throw new LocalizedException(__('"model" value should be specified'));
        }

        return $this->formatter->format($order, (string)$order->getOrderCurrencyCode());
    }
}
