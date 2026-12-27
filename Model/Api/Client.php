<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Model\Api;

use Dutify\LandedCost\Model\Config;
use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\HTTP\Client\Curl;
use Magento\Framework\HTTP\Client\CurlFactory;
use Magento\Framework\Serialize\Serializer\Json;

/**
 * HTTP client for the Dutify API.
 */
class Client
{
    private const TIMEOUT_SECONDS = 10;
    private const CONNECT_TIMEOUT_SECONDS = 4;
    private const USAGE_TIMEOUT_SECONDS = 4;
    private const MAX_ATTEMPTS = 2;
    private const RETRY_WITHIN_SECONDS = 2.0;

    /**
     * @param CurlFactory $curlFactory
     * @param Config $config
     * @param Json $json
     * @param ProductMetadataInterface $productMetadata
     */
    public function __construct(
        private readonly CurlFactory $curlFactory,
        private readonly Config $config,
        private readonly Json $json,
        private readonly ProductMetadataInterface $productMetadata
    ) {
    }

    /**
     * Create a landed cost calculation. Uses one Dutify credit.
     *
     * @param array<string,mixed> $payload
     * @param string $currencyCode Currency for the returned amounts
     * @param int|null $storeId
     * @return array<string,mixed>
     * @throws ApiException
     */
    public function calculateLandedCost(array $payload, string $currencyCode, ?int $storeId = null): array
    {
        $path = '/api/v1/landed_cost_calculator?output_currency_code=' . rawurlencode($currencyCode);
        $response = $this->send(
            $this->config->getApiBaseUrl($storeId) . $path,
            $this->config->getApiKey($storeId),
            (string)$this->json->serialize(['data' => $payload])
        );

        if (($response['data']['type'] ?? null) !== 'landed_cost_result'
            || !is_array($response['data']['attributes'] ?? null)
        ) {
            throw new ApiException(__('Dutify returned an unexpected response.'), 502);
        }

        return $response;
    }

    /**
     * Check that a key exists and its plan includes API access. Free of charge.
     *
     * @param string $apiKey
     * @param int|null $storeId
     * @return void
     * @throws ApiException
     */
    public function validateKey(string $apiKey, ?int $storeId = null): void
    {
        $this->send($this->config->getApiBaseUrl($storeId) . '/api/v1/countries/US', $apiKey);
    }

    /**
     * Landed cost credits for the current billing period. Free of charge.
     *
     * @param string $apiKey
     * @param string $baseUrl
     * @return array{used: int, allowance: int, remaining: int}
     * @throws ApiException
     */
    public function getUsage(string $apiKey, string $baseUrl): array
    {
        $response = $this->send(
            rtrim($baseUrl, '/') . '/api/v1/usage',
            $apiKey,
            null,
            self::USAGE_TIMEOUT_SECONDS,
            1
        );
        $usage = $response['data']['attributes']['landed_cost'] ?? null;
        if (!is_array($usage)) {
            throw new ApiException(__('Dutify returned an unexpected response.'), 502);
        }

        return [
            'used' => (int)($usage['used'] ?? 0),
            'allowance' => (int)($usage['allowance'] ?? 0),
            'remaining' => (int)($usage['remaining'] ?? 0),
        ];
    }

    /**
     * Send a request, retrying once when it fails quickly.
     *
     * A slow failure is not retried. Dutify may still finish and bill the first request, and the
     * shopper has already waited long enough.
     *
     * @param string $url
     * @param string $apiKey
     * @param string|null $body JSON body for a POST, null for a GET
     * @param int $timeout
     * @param int $maxAttempts
     * @return array<string,mixed>
     * @throws ApiException
     */
    private function send(
        string $url,
        string $apiKey,
        ?string $body = null,
        int $timeout = self::TIMEOUT_SECONDS,
        int $maxAttempts = self::MAX_ATTEMPTS
    ): array {
        for ($attempt = 1; true; $attempt++) {
            $startedAt = microtime(true);
            try {
                return $this->sendOnce($url, $apiKey, $body, $timeout);
            } catch (ApiException $e) {
                if (!$e->isOutage()
                    || $e->getCode() === 429
                    || $attempt >= $maxAttempts
                    || microtime(true) - $startedAt > self::RETRY_WITHIN_SECONDS
                ) {
                    throw $e;
                }
            }
        }
    }

    /**
     * Send one request and decode the response.
     *
     * @param string $url
     * @param string $apiKey
     * @param string|null $body
     * @param int $timeout
     * @return array<string,mixed>
     * @throws ApiException
     */
    private function sendOnce(string $url, string $apiKey, ?string $body, int $timeout): array
    {
        /** @var Curl $curl */
        $curl = $this->curlFactory->create();
        $curl->setTimeout($timeout);
        // @phpstan-ignore argument.type (the docblock says string, but cURL options are integers)
        $curl->setOption(CURLOPT_CONNECTTIMEOUT, self::CONNECT_TIMEOUT_SECONDS);
        $curl->setHeaders([
            'X-API-KEY' => $apiKey,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'User-Agent' => $this->getUserAgent(),
        ]);

        try {
            if ($body === null) {
                $curl->get($url);
            } else {
                $curl->post($url, $body);
            }
        } catch (\Exception $e) {
            throw new ApiException(__('Dutify could not be reached: %1', $e->getMessage()), 0, $e);
        }

        $status = (int)$curl->getStatus();
        try {
            $response = $this->json->unserialize((string)$curl->getBody());
        } catch (\InvalidArgumentException) {
            $response = null;
        }

        if ($status < 200 || $status >= 300) {
            throw new ApiException($this->describeError($status, $response), $status);
        }
        if (!is_array($response)) {
            throw new ApiException(__('Dutify returned an unexpected response.'), 502);
        }

        return $response;
    }

    /**
     * Turn an error response into a readable message.
     *
     * @param int $status
     * @param mixed $response
     * @return \Magento\Framework\Phrase
     */
    private function describeError(int $status, mixed $response): \Magento\Framework\Phrase
    {
        if ($status === 401) {
            return __('Dutify does not recognize this API key.');
        }

        $messages = [];
        $errors = is_array($response) ? ($response['data'] ?? []) : [];
        foreach (is_array($errors) ? $errors : [] as $error) {
            $attributes = $error['attributes'] ?? [];
            $attribute = (string)($attributes['attribute'] ?? '');
            $prefix = in_array($attribute, ['', 'base'], true) ? '' : $attribute . ' ';
            $messages[] = $prefix . ($attributes['message'] ?? '');
        }
        $detail = trim(implode('; ', array_filter($messages)));

        if ($status === 403) {
            return $detail !== ''
                ? __('Dutify refused access: %1', $detail)
                : __('Your Dutify plan does not include API access. Upgrade your plan at https://dutify.com/pricing.');
        }

        return $detail !== ''
            ? __('Dutify rejected the request (HTTP %1): %2', $status, $detail)
            : __('Dutify returned an error (HTTP %1).', $status);
    }

    /**
     * Identify the platform and module version to Dutify.
     *
     * @return string
     */
    private function getUserAgent(): string
    {
        return sprintf(
            'Magento/%s %s; Plugin/%s',
            $this->productMetadata->getEdition(),
            $this->productMetadata->getVersion(),
            Config::MODULE_VERSION
        );
    }
}
