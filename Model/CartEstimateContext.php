<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Model;

/**
 * Remembers why the current totals are being collected, when it is not for a real checkout.
 */
class CartEstimateContext
{
    /**
     * @var bool
     */
    private bool $active = false;

    /**
     * @var bool
     */
    private bool $ratesOnly = false;

    /**
     * Whether a cart page estimate is being collected.
     *
     * @return bool
     */
    public function isActive(): bool
    {
        return $this->active;
    }

    /**
     * Whether Magento is only listing shipping rates and will not use the totals.
     *
     * @return bool
     */
    public function isRatesOnly(): bool
    {
        return $this->ratesOnly;
    }

    /**
     * Run a callback as a cart page estimate.
     *
     * @param callable $callback
     * @return mixed
     */
    public function run(callable $callback): mixed
    {
        $previous = $this->active;
        $this->active = true;
        try {
            return $callback();
        } finally {
            $this->active = $previous;
        }
    }

    /**
     * Run a callback that only lists shipping rates.
     *
     * @param callable $callback
     * @return mixed
     */
    public function runRatesOnly(callable $callback): mixed
    {
        $previous = $this->ratesOnly;
        $this->ratesOnly = true;
        try {
            return $callback();
        } finally {
            $this->ratesOnly = $previous;
        }
    }
}
