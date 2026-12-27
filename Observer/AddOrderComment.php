<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Observer;

use Dutify\LandedCost\Model\Order\CommentBuilder;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

/**
 * Adds a comment with the duties breakdown to each new order. Customers do not see it.
 */
class AddOrderComment implements ObserverInterface
{
    /**
     * @param CommentBuilder $commentBuilder
     */
    public function __construct(private readonly CommentBuilder $commentBuilder)
    {
    }

    /**
     * @inheritdoc
     */
    public function execute(Observer $observer)
    {
        /** @var \Magento\Sales\Model\Order $order */
        $order = $observer->getEvent()->getData('order');
        $comment = $this->commentBuilder->build($order);
        if ($comment !== null) {
            $order->addCommentToStatusHistory($comment);
        }
    }
}
