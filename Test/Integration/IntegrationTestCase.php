<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Test\Integration;

use Dutify\LandedCost\Model\Api\Client;
use Dutify\LandedCost\Model\Cache\Type\LandedCost as LandedCostCache;
use Dutify\LandedCost\Model\Order\ChangedTotalGuard;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\Config\MutableScopeConfigInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Quote\Api\CartManagementInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\OrderFactory;
use Magento\Store\Model\ScopeInterface;
use Magento\TestFramework\Fixture\DataFixtureStorage;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Switches the module on with a fake Dutify API.
 */
abstract class IntegrationTestCase extends TestCase
{
    protected ObjectManagerInterface $objectManager;
    protected FakeClient $client;
    protected DataFixtureStorage $fixtures;

    /**
     * @var array<string, mixed>
     */
    private array $originalConfig = [];

    /**
     * Fixtures already build carts before setUp() runs, so replace the client earlier.
     */
    public static function setUpBeforeClass(): void
    {
        self::useFakeClient();
    }

    private static function useFakeClient(): void
    {
        Bootstrap::getObjectManager()->configure(['preferences' => [Client::class => FakeClient::class]]);
    }

    protected function setUp(): void
    {
        $this->objectManager = Bootstrap::getObjectManager();
        // Loading another area resets the object manager configuration.
        self::useFakeClient();
        $this->client = $this->objectManager->get(Client::class);
        $this->client->requests = [];
        $this->client->currencies = [];
        $this->client->failure = null;
        $this->fixtures = DataFixtureStorageManager::getStorage();
        $this->objectManager->get(CacheInterface::class)->clean([LandedCostCache::CACHE_TAG]);
        $this->config([
            'dutify/general/enabled' => '1',
            'dutify/general/api_key' => 'test-key',
        ]);
    }

    protected function tearDown(): void
    {
        $this->config($this->originalConfig);
        $this->originalConfig = [];
    }

    /**
     * Change settings until the end of the test.
     *
     * @param array<string, mixed> $values
     */
    protected function config(array $values): void
    {
        $config = $this->objectManager->get(MutableScopeConfigInterface::class);
        foreach ($values as $path => $value) {
            if (!array_key_exists($path, $this->originalConfig)) {
                $this->originalConfig[$path] = $config->getValue($path, ScopeInterface::SCOPE_STORE, 'default');
            }
            $config->setValue($path, $value, ScopeInterface::SCOPE_STORE, 'default');
        }
    }

    /**
     * Collect the totals of the fixture cart and save it, as checkout requests do.
     */
    protected function collectCart(string $fixture = 'cart'): Quote
    {
        $repository = $this->objectManager->get(CartRepositoryInterface::class);
        // Every request loads the cart from the database, so forget the one built by the fixtures.
        $repository->_resetState();
        $this->objectManager->get(ChangedTotalGuard::class)->_resetState();
        $quote = $repository->get($this->fixtures->get($fixture)->getId());
        $quote->setTotalsCollectedFlag(false)->collectTotals();
        $repository->save($quote);

        return $quote;
    }

    /**
     * Order the fixture cart and load the order from the database.
     */
    protected function placeOrder(Quote $quote): Order
    {
        $orderId = $this->objectManager->create(CartManagementInterface::class)->placeOrder($quote->getId());

        return $this->loadOrder((int)$orderId);
    }

    protected function loadOrder(int $orderId): Order
    {
        return $this->objectManager->get(OrderFactory::class)->create()->load($orderId);
    }
}
