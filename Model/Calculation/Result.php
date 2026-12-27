<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Model\Calculation;

/**
 * Amounts returned by Dutify for one shipment, in the store's base currency.
 */
class Result
{
    /**
     * @param string $calculationId
     * @param float $duty
     * @param float $salesTax
     * @param float $additionalTax
     * @param float $excise
     * @param float $handling
     * @param array<int,string> $hsCodes HS code by line position
     * @param int $calculatedAt Unix timestamp
     */
    public function __construct(
        public readonly string $calculationId,
        public readonly float $duty,
        public readonly float $salesTax,
        public readonly float $additionalTax,
        public readonly float $excise,
        public readonly float $handling,
        public readonly array $hsCodes,
        public readonly int $calculatedAt
    ) {
    }

    /**
     * Read an API response.
     *
     * @param array<string,mixed> $response
     * @param Request $request
     * @param int $now
     * @return self
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- named constructor
    public static function fromResponse(array $response, Request $request, int $now): self
    {
        $positions = [];
        foreach ($request->payload['line_items'] as $position => $line) {
            $positions[(string)$line['external_id']] = $position;
        }

        $hsCodes = [];
        foreach ($response['included'] ?? [] as $included) {
            $attributes = $included['attributes'] ?? [];
            $position = $positions[(string)($attributes['external_id'] ?? '')] ?? null;
            if (($included['type'] ?? '') === 'landed_cost_result_item'
                && $position !== null
                && !empty($attributes['hs_code'])
            ) {
                $hsCodes[$position] = (string)$attributes['hs_code'];
            }
        }

        $amounts = $response['data']['attributes'];

        return new self(
            (string)($response['data']['id'] ?? ''),
            (float)($amounts['duty_total'] ?? 0),
            (float)($amounts['sales_tax_total'] ?? 0),
            (float)($amounts['additional_tax_and_charges_total'] ?? 0),
            (float)($amounts['excise_total'] ?? 0),
            (float)($amounts['handling_fee_total'] ?? 0),
            $hsCodes,
            $now
        );
    }

    /**
     * Restore a result saved with toArray(), or null when the data is unusable.
     *
     * @param mixed $data
     * @return self|null
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- named constructor
    public static function fromArray(mixed $data): ?self
    {
        if (!is_array($data) || !isset($data['calculation_id'], $data['calculated_at'])) {
            return null;
        }

        return new self(
            (string)$data['calculation_id'],
            (float)($data['duty'] ?? 0),
            (float)($data['sales_tax'] ?? 0),
            (float)($data['additional_tax'] ?? 0),
            (float)($data['excise'] ?? 0),
            (float)($data['handling'] ?? 0),
            (array)($data['hs_codes'] ?? []),
            (int)$data['calculated_at']
        );
    }

    /**
     * Data to save with the quote, the order and the cache.
     *
     * @return array<string,mixed>
     */
    public function toArray(): array
    {
        return [
            'calculation_id' => $this->calculationId,
            'duty' => $this->duty,
            'sales_tax' => $this->salesTax,
            'additional_tax' => $this->additionalTax,
            'excise' => $this->excise,
            'handling' => $this->handling,
            'hs_codes' => $this->hsCodes,
            'calculated_at' => $this->calculatedAt,
        ];
    }
}
