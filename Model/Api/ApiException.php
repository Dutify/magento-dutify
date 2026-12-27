<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Model\Api;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;

/**
 * A Dutify API call failed. The code is the HTTP status, or 0 when there was no response.
 */
class ApiException extends LocalizedException
{
    /**
     * @param Phrase $phrase
     * @param int $status
     * @param \Exception|null $cause
     */
    public function __construct(Phrase $phrase, int $status = 0, ?\Exception $cause = null)
    {
        parent::__construct($phrase, $cause, $status);
    }

    /**
     * Whether Dutify itself is unreachable or overloaded, as opposed to rejecting this request.
     *
     * @return bool
     */
    public function isOutage(): bool
    {
        return $this->code === 0 || $this->code === 429 || $this->code >= 500;
    }

    /**
     * Whether the merchant has to act: a bad key, a plan without API access, or no credits left.
     *
     * @return bool
     */
    public function isAccountProblem(): bool
    {
        return in_array($this->code, [401, 403], true)
            || ($this->code === 422 && stripos($this->getMessage(), 'enough credits') !== false);
    }
}
