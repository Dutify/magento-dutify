<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Test\Integration;

use Dutify\LandedCost\Model\Api\ApiException;
use Dutify\LandedCost\Model\Api\Client;

/**
 * Answers like the Dutify API without using the network.
 *
 * Duty is 10% of the goods, import tax 20% of goods and shipping, other charges 5.00, handling 3.00.
 */
class FakeClient extends Client
{
    /**
     * @var array<int, array<string, mixed>>
     */
    public array $requests = [];

    /**
     * @var string[]
     */
    public array $currencies = [];

    /**
     * @var ApiException|null
     */
    public ?ApiException $failure = null;

    /**
     * No collaborators needed.
     */
    // phpcs:ignore Magento2.Functions.DiscouragedFunction, Generic.CodeAnalysis.UselessOverridingMethod
    public function __construct()
    {
    }

    /**
     * @inheritdoc
     */
    public function calculateLandedCost(array $payload, string $currencyCode, ?int $storeId = null): array
    {
        $this->requests[] = $payload;
        $this->currencies[] = $currencyCode;
        if ($this->failure) {
            throw $this->failure;
        }

        $goods = 0.0;
        $included = [];
        foreach ($payload['line_items'] as $index => $line) {
            $goods += (float)$line['unit_price'] * $line['quantity'];
            $included[] = ['type' => 'landed_cost_result_item', 'attributes' => [
                'external_id' => $line['external_id'],
                'hs_code' => $line['product_classification_hs']
                    ?? sprintf('HS-%s%s-%d', $payload['import_country_code'], $payload['import_state_code'], $index),
            ]];
        }

        return [
            'data' => ['id' => '900' . count($this->requests), 'type' => 'landed_cost_result', 'attributes' => [
                'duty_total' => (string)round($goods * 0.1, 2),
                'sales_tax_total' => (string)round(($goods + (float)$payload['shipping_cost']) * 0.2, 2),
                'additional_tax_and_charges_total' => '5.0',
                'excise_total' => '0.0',
                'handling_fee_total' => '3.0',
            ]],
            'included' => $included,
        ];
    }

    /**
     * @inheritdoc
     */
    public function validateKey(string $apiKey, ?int $storeId = null): void
    {
        if ($apiKey !== 'test-key') {
            throw new ApiException(__('Dutify does not recognize this API key.'), 401);
        }
    }

    /**
     * @inheritdoc
     */
    public function getUsage(string $apiKey, string $baseUrl): array
    {
        return ['used' => 3, 'allowance' => 10, 'remaining' => 7];
    }
}
