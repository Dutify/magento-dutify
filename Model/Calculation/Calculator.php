<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Model\Calculation;

use Dutify\LandedCost\Model\Api\ApiException;
use Dutify\LandedCost\Model\Api\Client;
use Dutify\LandedCost\Model\Cache\Type\LandedCost as LandedCostCache;
use Dutify\LandedCost\Model\Config;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Psr\Log\LoggerInterface;

/**
 * Gets landed cost results while calling the API, which uses paid credits, as rarely as possible.
 */
class Calculator
{
    public const ACCOUNT_PROBLEM_KEY = 'dutify_account_problem_';

    private const ACCOUNT_PROBLEM_LIFETIME = 86400;
    private const RESULT_LIFETIME = 600;
    private const SAVED_RESULT_LIFETIME = 86400;
    private const FAILURE_LIFETIME = 30;

    /**
     * @param Client $client
     * @param Config $config
     * @param LandedCostCache $cache
     * @param CacheInterface $failureCache Always available, even when the Dutify cache type is off
     * @param Json $json
     * @param DateTime $dateTime
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly Client $client,
        private readonly Config $config,
        private readonly LandedCostCache $cache,
        private readonly CacheInterface $failureCache,
        private readonly Json $json,
        private readonly DateTime $dateTime,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Hash that identifies a request for this store's account.
     *
     * @param Request $request
     * @param int $storeId
     * @return string
     */
    public function getHash(Request $request, int $storeId): string
    {
        return hash('sha256', implode('|', [
            $this->config->getAccountId($storeId),
            $request->getFingerprint(),
        ]));
    }

    /**
     * Get the landed cost of a request.
     *
     * @param Request $request
     * @param int $storeId
     * @param string|null $savedHash Hash of the result saved with the quote address
     * @param string|null $savedResult JSON of that result
     * @return Result
     * @throws UnavailableException
     */
    public function calculate(
        Request $request,
        int $storeId,
        ?string $savedHash = null,
        ?string $savedResult = null
    ): Result {
        $hash = $this->getHash($request, $storeId);
        $now = (int)$this->dateTime->gmtTimestamp();

        if ($savedHash === $hash) {
            $result = Result::fromArray($this->decode($savedResult));
            if ($result !== null && $now - $result->calculatedAt < self::SAVED_RESULT_LIFETIME) {
                return $result;
            }
        }

        $result = Result::fromArray($this->decode($this->cache->load('dutify_result_' . $hash)));
        if ($result !== null) {
            return $result;
        }

        // After a failure, wait a little before trying again. Totals are collected several times
        // per page, and each try can take as long as the API timeout.
        $outageKey = 'dutify_outage_' . $this->config->getAccountId($storeId);
        $failureKey = 'dutify_failure_' . $hash;
        if ($this->failureCache->load($outageKey)) {
            throw new UnavailableException(true);
        }
        if ($this->failureCache->load($failureKey)) {
            throw new UnavailableException(false);
        }

        try {
            $response = $this->client->calculateLandedCost($request->payload, $request->currencyCode, $storeId);
        } catch (ApiException $e) {
            $this->logger->error(
                'Dutify calculation failed: ' . $e->getMessage(),
                ['reference' => $request->payload['external_reference'] ?? null, 'status' => $e->getCode()]
            );
            $this->failureCache->save(
                '1',
                $e->isOutage() ? $outageKey : $failureKey,
                [LandedCostCache::CACHE_TAG],
                self::FAILURE_LIFETIME
            );
            if ($e->isAccountProblem()) {
                $this->failureCache->save(
                    $e->getMessage(),
                    self::ACCOUNT_PROBLEM_KEY . $this->config->getAccountId($storeId),
                    [LandedCostCache::CACHE_TAG],
                    self::ACCOUNT_PROBLEM_LIFETIME
                );
            }

            throw new UnavailableException($e->isOutage());
        }
        $this->failureCache->remove(self::ACCOUNT_PROBLEM_KEY . $this->config->getAccountId($storeId));

        $result = Result::fromResponse($response, $request, $now);
        $this->cache->save(
            (string)$this->json->serialize($result->toArray()),
            'dutify_result_' . $hash,
            [],
            self::RESULT_LIFETIME
        );

        return $result;
    }

    /**
     * Decode JSON, treating anything unreadable as missing.
     *
     * @param mixed $value
     * @return mixed
     */
    private function decode(mixed $value): mixed
    {
        if (!is_string($value) || $value === '') {
            return null;
        }

        try {
            return $this->json->unserialize($value);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }
}
