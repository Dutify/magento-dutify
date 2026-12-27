<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Test\Unit\Model\Api;

use Dutify\LandedCost\Model\Api\ApiException;
use Dutify\LandedCost\Model\Api\Client;
use Dutify\LandedCost\Model\Config;
use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\HTTP\Client\Curl;
use Magento\Framework\HTTP\Client\CurlFactory;
use Magento\Framework\Serialize\Serializer\Json;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class ClientTest extends TestCase
{
    /**
     * @var array<int, array<string, mixed>>
     */
    private array $sent = [];

    /**
     * Client whose HTTP calls return the given responses in order.
     *
     * @param array<int, array{int, string}|\Exception|\Closure> $responses
     */
    private function client(array $responses): Client
    {
        $factory = $this->createMock(CurlFactory::class);
        $factory->method('create')->willReturnCallback(function () use (&$responses) {
            $response = array_shift($responses);
            $this->assertNotNull($response, 'More requests were sent than expected');
            $index = count($this->sent);
            $this->sent[$index] = [];

            $curl = $this->createMock(Curl::class);
            $curl->method('setHeaders')->willReturnCallback(function ($headers) use ($index) {
                $this->sent[$index]['headers'] = $headers;
            });
            $curl->method('setTimeout')->willReturnCallback(function ($timeout) use ($index) {
                $this->sent[$index]['timeout'] = $timeout;
            });
            $send = function (string $verb) use ($index, $response) {
                return function ($url, $body = null) use ($verb, $index, $response) {
                    $this->sent[$index] += ['verb' => $verb, 'url' => $url, 'body' => $body];
                    if ($response instanceof \Closure) {
                        $response();
                    }
                    if ($response instanceof \Exception) {
                        throw $response;
                    }
                };
            };
            $curl->method('get')->willReturnCallback($send('GET'));
            $curl->method('post')->willReturnCallback($send('POST'));
            if (is_array($response)) {
                $curl->method('getStatus')->willReturn($response[0]);
                $curl->method('getBody')->willReturn($response[1]);
            }

            return $curl;
        });

        $config = $this->createMock(Config::class);
        $config->method('getApiBaseUrl')->willReturn('https://dutify.com');
        $config->method('getApiKey')->willReturn('secret');
        $metadata = $this->createMock(ProductMetadataInterface::class);
        $metadata->method('getEdition')->willReturn('Community');
        $metadata->method('getVersion')->willReturn('2.4.9');

        return new Client($factory, $config, new Json(), $metadata);
    }

    public function testSendsTheCalculationRequest(): void
    {
        $body = '{"data":{"id":"5","type":"landed_cost_result","attributes":{"duty_total":"1"}}}';
        $response = $this->client([[201, $body]])->calculateLandedCost(['import_country_code' => 'CA'], 'USD', 1);

        $this->assertSame('5', $response['data']['id']);
        $this->assertSame('POST', $this->sent[0]['verb']);
        $this->assertSame(
            'https://dutify.com/api/v1/landed_cost_calculator?output_currency_code=USD',
            $this->sent[0]['url']
        );
        $this->assertSame('{"data":{"import_country_code":"CA"}}', $this->sent[0]['body']);
        $this->assertSame('secret', $this->sent[0]['headers']['X-API-KEY']);
        $this->assertSame('application/json', $this->sent[0]['headers']['Content-Type']);
        $this->assertSame(
            'Magento/Community 2.4.9; Plugin/' . Config::MODULE_VERSION,
            $this->sent[0]['headers']['User-Agent']
        );
        $this->assertSame(10, $this->sent[0]['timeout']);
    }

    public function testRetriesOnceAfterAnOutage(): void
    {
        $ok = '{"data":{"id":"5","type":"landed_cost_result","attributes":{}}}';
        $this->client([new \Exception('timed out'), [201, $ok]])->calculateLandedCost([], 'USD');
        $this->assertCount(2, $this->sent);
    }

    public function testGivesUpAfterTheSecondOutage(): void
    {
        try {
            $this->client([[503, ''], new \Exception('timed out')])->calculateLandedCost([], 'USD');
            $this->fail('An exception was expected');
        } catch (ApiException $e) {
            $this->assertTrue($e->isOutage());
            $this->assertStringContainsString('timed out', $e->getMessage());
        }
        $this->assertCount(2, $this->sent);
    }

    public function testDoesNotRetryWhenRateLimited(): void
    {
        try {
            $this->client([[429, '']])->calculateLandedCost([], 'USD');
            $this->fail('An exception was expected');
        } catch (ApiException $e) {
            $this->assertTrue($e->isOutage());
        }
        $this->assertCount(1, $this->sent);
    }

    public function testDoesNotRetryASlowFailure(): void
    {
        $slow = static function () {
            usleep(2_100_000);
            throw new \Exception('timed out');
        };
        $this->expectException(ApiException::class);
        $this->client([$slow])->calculateLandedCost([], 'USD');
    }

    #[DataProvider('rejections')]
    public function testDoesNotRetryRejections(int $status, string $body, string $message): void
    {
        try {
            $this->client([[$status, $body]])->validateKey('entered-key');
            $this->fail('An exception was expected');
        } catch (ApiException $e) {
            $this->assertFalse($e->isOutage());
            $this->assertSame($status, $e->getCode());
            $this->assertStringContainsString($message, $e->getMessage());
        }
        $this->assertSame('GET', $this->sent[0]['verb']);
        $this->assertSame('https://dutify.com/api/v1/countries/US', $this->sent[0]['url']);
        $this->assertSame('entered-key', $this->sent[0]['headers']['X-API-KEY']);
    }

    /**
     * @return array<string, array{int, string, string}>
     */
    public static function rejections(): array
    {
        $error = static fn (?string $attribute, string $message) => (string)json_encode(
            ['data' => [['type' => 'error', 'attributes' => ['attribute' => $attribute, 'message' => $message]]]]
        );

        return [
            'unknown key' => [401, '{}', 'does not recognize this API key'],
            'plan without API access' => [403, $error(null, 'Upgrade your plan'), 'Upgrade your plan'],
            'plan without details' => [403, '', 'plan does not include API access'],
            'invalid field' => [422, $error('line_items', 'must not be empty'), 'line_items must not be empty'],
            'general error' => [422, $error('base', 'Not enough credits'), ': Not enough credits'],
            'unreadable error' => [404, '<html>', 'HTTP 404'],
        ];
    }

    #[DataProvider('unexpectedBodies')]
    public function testRejectsUnexpectedSuccessBodies(string $body): void
    {
        $this->expectException(ApiException::class);
        $this->client([[200, $body], [200, $body]])->calculateLandedCost([], 'USD');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unexpectedBodies(): array
    {
        return [
            'html' => ['<html>'],
            'scalar' => ['"ok"'],
            'other type' => ['{"data":{"type":"error","attributes":{}}}'],
            'no attributes' => ['{"data":{"type":"landed_cost_result"}}'],
        ];
    }

    public function testReadsUsage(): void
    {
        $body = '{"data":{"attributes":{"landed_cost":{"used":3,"allowance":10,"remaining":7}}}}';
        $usage = $this->client([[200, $body]])->getUsage('k', 'https://example.test/');

        $this->assertSame(['used' => 3, 'allowance' => 10, 'remaining' => 7], $usage);
        $this->assertSame('https://example.test/api/v1/usage', $this->sent[0]['url']);
        $this->assertLessThan(10, $this->sent[0]['timeout'], 'The settings page must not hang for long');
    }

    public function testUsageIsNotRetried(): void
    {
        $this->expectException(ApiException::class);
        $this->client([[500, '']])->getUsage('k', 'https://example.test');
    }

    public function testRecognizesAccountProblems(): void
    {
        $this->assertTrue((new ApiException(__('x'), 401))->isAccountProblem());
        $this->assertTrue((new ApiException(__('x'), 403))->isAccountProblem());
        $this->assertTrue((new ApiException(__("You don't have enough credits!"), 422))->isAccountProblem());
        $this->assertFalse((new ApiException(__('line_items must not be empty'), 422))->isAccountProblem());
        $this->assertFalse((new ApiException(__('x'), 503))->isAccountProblem());
    }

    public function testRateLimitCountsAsOutage(): void
    {
        $this->assertTrue((new ApiException(__('x'), 429))->isOutage());
        $this->assertTrue((new ApiException(__('x')))->isOutage());
        $this->assertFalse((new ApiException(__('x'), 422))->isOutage());
    }
}
