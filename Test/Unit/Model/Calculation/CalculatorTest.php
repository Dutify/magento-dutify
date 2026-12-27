<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Test\Unit\Model\Calculation;

use Dutify\LandedCost\Model\Api\ApiException;
use Dutify\LandedCost\Model\Api\Client;
use Dutify\LandedCost\Model\Cache\Type\LandedCost as LandedCostCache;
use Dutify\LandedCost\Model\Calculation\Calculator;
use Dutify\LandedCost\Model\Calculation\Request;
use Dutify\LandedCost\Model\Calculation\Result;
use Dutify\LandedCost\Model\Calculation\UnavailableException;
use Dutify\LandedCost\Model\Config;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\Stdlib\DateTime\DateTime;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[AllowMockObjectsWithoutExpectations]
class CalculatorTest extends TestCase
{
    private const NOW = 1_800_000_000;

    private const RESPONSE = [
        'data' => ['id' => '77', 'type' => 'landed_cost_result', 'attributes' => [
            'duty_total' => '6.8',
            'sales_tax_total' => '15.6',
            'additional_tax_and_charges_total' => '5.0',
            'excise_total' => '1.0',
            'handling_fee_total' => '3.0',
        ]],
        'included' => [
            ['type' => 'calculation_note', 'attributes' => ['note' => 'x']],
            ['type' => 'landed_cost_result_item', 'attributes' => ['external_id' => '12', 'hs_code' => 'B']],
            ['type' => 'landed_cost_result_item', 'attributes' => ['external_id' => '11', 'hs_code' => 'A']],
            ['type' => 'landed_cost_result_item', 'attributes' => ['external_id' => 'other', 'hs_code' => 'C']],
        ],
    ];

    private Client&MockObject $client;
    private LoggerInterface&MockObject $logger;
    private string $apiKey = 'key';

    /**
     * @var array<string, array{string, int}>
     */
    private array $cached = [];

    protected function setUp(): void
    {
        $this->client = $this->createMock(Client::class);
        $this->logger = $this->createMock(LoggerInterface::class);
    }

    private function calculator(): Calculator
    {
        $config = $this->createMock(Config::class);
        $config->method('getAccountId')->with(1)->willReturnCallback(fn () => hash('sha256', $this->apiKey));
        $caches = [];
        foreach ([LandedCostCache::class, CacheInterface::class] as $class) {
            $cache = $this->createMock($class);
            $cache->method('load')->willReturnCallback(fn ($id) => $this->cached[$id][0] ?? false);
            $cache->method('save')->willReturnCallback(function ($data, $id, $tags = [], $lifetime = null) {
                $this->cached[$id] = [$data, $lifetime];

                return true;
            });
            if ($class === CacheInterface::class) {
                $cache->method('remove')->willReturnCallback(function ($id) {
                    unset($this->cached[$id]);

                    return true;
                });
            }
            $caches[] = $cache;
        }
        $dateTime = $this->createMock(DateTime::class);
        $dateTime->method('gmtTimestamp')->willReturn(self::NOW);

        return new Calculator($this->client, $config, $caches[0], $caches[1], new Json(), $dateTime, $this->logger);
    }

    /**
     * Whether the failure is temporary, or null when there is a result.
     */
    private function failure(Calculator $calculator, Request $request): ?bool
    {
        try {
            $calculator->calculate($request, 1);

            return null;
        } catch (UnavailableException $e) {
            return $e->temporary;
        }
    }

    private function request(string $price = '34.0000'): Request
    {
        return new Request([
            'external_reference' => 'magento:default:7',
            'line_items' => [
                ['external_id' => '11', 'unit_price' => $price],
                ['external_id' => '12', 'unit_price' => '1.0000'],
            ],
        ], [], 'USD');
    }

    public function testReadsTheResponse(): void
    {
        $request = $this->request();
        $this->client->expects($this->once())->method('calculateLandedCost')
            ->with($request->payload, 'USD', 1)->willReturn(self::RESPONSE);

        $result = $this->calculator()->calculate($request, 1);
        $this->assertSame(
            ['77', 6.8, 15.6, 5.0, 1.0, 3.0],
            [
                $result->calculationId, $result->duty, $result->salesTax,
                $result->additionalTax, $result->excise, $result->handling,
            ]
        );
        $this->assertEquals([0 => 'A', 1 => 'B'], $result->hsCodes);
        $this->assertSame(self::NOW, $result->calculatedAt);
    }

    public function testRepeatedRequestsUseTheCache(): void
    {
        $this->client->expects($this->once())->method('calculateLandedCost')->willReturn(self::RESPONSE);
        $calculator = $this->calculator();

        $first = $calculator->calculate($this->request(), 1);
        $this->assertEquals($first, $calculator->calculate($this->request(), 1));
        $this->assertSame([600], array_column($this->cached, 1));
    }

    public function testAChangedCartOrAccountIsCalculatedAgain(): void
    {
        $this->client->expects($this->exactly(3))->method('calculateLandedCost')->willReturn(self::RESPONSE);
        $calculator = $this->calculator();

        $calculator->calculate($this->request(), 1);
        $calculator->calculate($this->request('35.0000'), 1);
        $this->apiKey = 'another account';
        $calculator->calculate($this->request(), 1);
    }

    public function testTheSavedResultIsReusedWhileItMatches(): void
    {
        $calculator = $this->calculator();
        $hash = $calculator->getHash($this->request(), 1);
        $saved = static fn (int $age) => (string)json_encode(
            (new Result('5', 1.0, 0.0, 0.0, 0.0, 0.0, [1 => 'X'], self::NOW - $age))->toArray()
        );

        $this->client->expects($this->exactly(3))->method('calculateLandedCost')
            ->willReturnCallback(function () {
                $this->cached = [];

                return self::RESPONSE;
            });

        $reused = $calculator->calculate($this->request(), 1, $hash, $saved(3600));
        $this->assertSame('5', $reused->calculationId);
        $this->assertSame([1 => 'X'], $reused->hsCodes);

        $this->assertSame('77', $calculator->calculate($this->request(), 1, $hash, $saved(86400))->calculationId);
        $this->cached = [];
        $this->assertSame('77', $calculator->calculate($this->request(), 1, 'old', $saved(1))->calculationId);
        $this->cached = [];
        $this->assertSame('77', $calculator->calculate($this->request(), 1, $hash, '{broken')->calculationId);
    }

    public function testARejectionOnlyBlocksTheSameRequest(): void
    {
        $this->client->expects($this->exactly(2))->method('calculateLandedCost')
            ->willReturnCallback(function (array $payload) {
                if ($payload['line_items'][0]['unit_price'] === '34.0000') {
                    throw new ApiException(__('Not supported'), 422);
                }

                return self::RESPONSE;
            });
        $this->logger->expects($this->once())->method('error')
            ->with($this->stringContains('Not supported'), $this->arrayHasKey('reference'));
        $calculator = $this->calculator();

        $this->assertFalse($this->failure($calculator, $this->request()));
        $this->assertFalse($this->failure($calculator, $this->request()), 'The failure is remembered');
        $this->assertSame([30], array_column($this->cached, 1));
        $this->assertNotNull($calculator->calculate($this->request('1.0000'), 1));
    }

    public function testAnOutagePausesEveryRequest(): void
    {
        $this->client->expects($this->once())->method('calculateLandedCost')
            ->willThrowException(new ApiException(__('down'), 503));
        $calculator = $this->calculator();

        $this->assertTrue($this->failure($calculator, $this->request()));
        $this->assertTrue($this->failure($calculator, $this->request('1.0000')));
        $this->assertSame([30], array_column($this->cached, 1));
    }

    #[TestWith([401, 'Unknown key', true])]
    #[TestWith([403, 'No API access', true])]
    #[TestWith([422, "You don't have enough credits!", true])]
    #[TestWith([422, 'Country not supported', false])]
    #[TestWith([503, 'down', false])]
    public function testAccountProblemsAreKeptForTheMerchantUntilACallSucceeds(
        int $status,
        string $message,
        bool $isKept
    ): void {
        $failure = new ApiException(__($message), $status);
        $this->client->method('calculateLandedCost')->willReturnCallback(static function () use (&$failure) {
            return $failure ? throw $failure : self::RESPONSE;
        });
        $calculator = $this->calculator();
        $key = Calculator::ACCOUNT_PROBLEM_KEY . hash('sha256', $this->apiKey);

        $this->failure($calculator, $this->request());
        $this->assertSame($isKept ? $message : null, $this->cached[$key][0] ?? null);

        $failure = null;
        $this->cached = array_intersect_key($this->cached, [$key => true]);
        $this->assertNull($this->failure($calculator, $this->request()));
        $this->assertArrayNotHasKey($key, $this->cached);
    }

    public function testKeysAreNotStoredInTheCache(): void
    {
        $this->client->method('calculateLandedCost')->willReturn(self::RESPONSE);
        $this->apiKey = 'top-secret';
        $this->calculator()->calculate($this->request(), 1);

        $this->assertStringNotContainsString('top-secret', (string)json_encode($this->cached));
    }
}
