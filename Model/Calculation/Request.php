<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Model\Calculation;

use Magento\Quote\Model\Quote\Item\AbstractItem;

/**
 * A landed cost request together with the quote items behind each of its lines.
 */
class Request
{
    /**
     * @param array<string,mixed> $payload Body of the API request
     * @param array<int,AbstractItem> $items Quote item for each line item, by line position
     * @param string $currencyCode Currency of the amounts, both in and out
     */
    public function __construct(
        public readonly array $payload,
        public readonly array $items,
        public readonly string $currencyCode
    ) {
    }

    /**
     * Fingerprint of everything that can change the result.
     *
     * References are left out: a quote item has no ID until it is first saved, and identical
     * carts should share a cached result.
     *
     * @return string
     */
    public function getFingerprint(): string
    {
        $payload = $this->payload;
        unset($payload['external_reference'], $payload['description']);
        foreach (array_keys($payload['line_items']) as $index) {
            unset($payload['line_items'][$index]['external_id']);
        }

        return (string)json_encode([$payload, $this->currencyCode], JSON_THROW_ON_ERROR);
    }
}
