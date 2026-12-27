<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Model\Calculation;

/**
 * Dutify could not provide a result.
 */
class UnavailableException extends \Exception
{
    /**
     * @param bool $temporary False when trying again with the same cart cannot help
     */
    public function __construct(public readonly bool $temporary)
    {
        parent::__construct('Dutify could not calculate duties for this request.');
    }
}
