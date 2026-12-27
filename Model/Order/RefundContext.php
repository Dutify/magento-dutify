<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Model\Order;

use Magento\Framework\ObjectManager\ResetAfterRequestInterface;

/**
 * Carries the requested duties refund to the credit memo totals.
 *
 * Magento builds a credit memo and collects its totals in one call that takes no custom values.
 */
class RefundContext implements ResetAfterRequestInterface
{
    /**
     * Amount in base currency, or null when none was given.
     *
     * @var float|null
     */
    private ?float $baseAmount = null;

    /**
     * @var bool
     */
    private bool $refundAllByDefault = false;

    /**
     * Create a credit memo with these refund settings.
     *
     * @param float|null $baseAmount
     * @param bool $refundAllByDefault Refund everything left when no amount is given. Only for the
     *                                 admin form, where the merchant sees the amount and can change it.
     * @param callable $callback
     * @return mixed
     */
    public function run(?float $baseAmount, bool $refundAllByDefault, callable $callback): mixed
    {
        $previous = [$this->baseAmount, $this->refundAllByDefault];
        [$this->baseAmount, $this->refundAllByDefault] = [$baseAmount, $refundAllByDefault];
        try {
            return $callback();
        } finally {
            [$this->baseAmount, $this->refundAllByDefault] = $previous;
        }
    }

    /**
     * Requested amount in base currency, or null when none was given.
     *
     * @return float|null
     */
    public function getBaseAmount(): ?float
    {
        return $this->baseAmount;
    }

    /**
     * Whether everything left is refunded when no amount is given.
     *
     * @return bool
     */
    public function isRefundAllByDefault(): bool
    {
        return $this->refundAllByDefault;
    }

    /**
     * @inheritdoc
     */
    public function _resetState(): void
    {
        $this->baseAmount = null;
        $this->refundAllByDefault = false;
    }
}
