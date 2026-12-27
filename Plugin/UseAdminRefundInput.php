<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Plugin;

use Dutify\LandedCost\Model\Order\RefundContext;
use Magento\Framework\Locale\FormatInterface;
use Magento\Sales\Controller\Adminhtml\Order\CreditmemoLoader;

/**
 * Uses the "Refund Duties & Taxes" amount entered in the admin credit memo form.
 */
class UseAdminRefundInput
{
    public const INPUT = 'base_dutify_refund';

    /**
     * @param RefundContext $context
     * @param FormatInterface $localeFormat
     */
    public function __construct(
        private readonly RefundContext $context,
        private readonly FormatInterface $localeFormat
    ) {
    }

    /**
     * Build the credit memo with the entered amount, or with everything that is left.
     *
     * @param CreditmemoLoader $subject
     * @param callable $proceed
     * @return \Magento\Sales\Model\Order\Creditmemo|false
     */
    public function aroundLoad(CreditmemoLoader $subject, callable $proceed)
    {
        $input = $subject->getData('creditmemo');
        $value = is_array($input) ? trim((string)($input[self::INPUT] ?? '')) : '';
        $amount = $value === '' ? null : (float)$this->localeFormat->getNumber($value);

        return $this->context->run($amount, true, $proceed);
    }
}
