<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Test\Integration;

use Dutify\LandedCost\Model\Api\ApiException;
use Dutify\LandedCost\Model\Cache\Type\LandedCost as LandedCostCache;
use Dutify\LandedCost\Model\Order\DutiesException;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Checkout\Api\Data\ShippingInformationInterfaceFactory;
use Magento\Checkout\Api\Data\TotalsInformationInterfaceFactory;
use Magento\Checkout\Api\PaymentInformationManagementInterface;
use Magento\Checkout\Api\ShippingInformationManagementInterface;
use Magento\Checkout\Api\TotalsInformationManagementInterface;
use Magento\Checkout\Test\Fixture\SetBillingAddress;
use Magento\Checkout\Test\Fixture\SetDeliveryMethod;
use Magento\Checkout\Test\Fixture\SetGuestEmail;
use Magento\Checkout\Test\Fixture\SetPaymentMethod;
use Magento\Checkout\Test\Fixture\SetShippingAddress;
use Magento\ConfigurableProduct\Test\Fixture\AddProductToCart as AddConfigurableToCart;
use Magento\ConfigurableProduct\Test\Fixture\Attribute as AttributeFixture;
use Magento\ConfigurableProduct\Test\Fixture\Product as ConfigurableFixture;
use Magento\Directory\Model\Currency;
use Magento\Framework\App\CacheInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\CartTotalRepositoryInterface;
use Magento\Quote\Api\Data\AddressInterfaceFactory;
use Magento\Quote\Api\Data\PaymentInterfaceFactory;
use Magento\Quote\Api\ShipmentEstimationInterface;
use Magento\Quote\Test\Fixture\AddProductToCart;
use Magento\Quote\Test\Fixture\GuestCart;
use Magento\SalesRule\Test\Fixture\Rule as CartRule;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DbIsolation;

/**
 * Prices a cart of two items at 40.00 shipped to Great Britain for 10.00.
 *
 * Expected amounts: duty 8.00, import tax 18.00, other charges 5.00, handling 3.00, in total 34.00.
 */
#[
    DbIsolation(true),
    DataFixture(ProductFixture::class, [
        'price' => 40,
        'custom_attributes' => [
            ['attribute_code' => 'dutify_hs_code', 'value' => '4202.92'],
            ['attribute_code' => 'dutify_hs_country', 'value' => 'US'],
            ['attribute_code' => 'country_of_manufacture', 'value' => 'CN'],
        ],
    ], 'product'),
    DataFixture(GuestCart::class, as: 'cart'),
    DataFixture(AddProductToCart::class, ['cart_id' => '$cart.id$', 'product_id' => '$product.id$', 'qty' => 2]),
    DataFixture(SetGuestEmail::class, ['cart_id' => '$cart.id$']),
    DataFixture(SetBillingAddress::class, ['cart_id' => '$cart.id$']),
    DataFixture(SetShippingAddress::class, ['cart_id' => '$cart.id$', 'address' => self::ADDRESS]),
    DataFixture(SetDeliveryMethod::class, ['cart_id' => '$cart.id$']),
    DataFixture(SetPaymentMethod::class, ['cart_id' => '$cart.id$'])
]
class CheckoutTest extends IntegrationTestCase
{
    private const ADDRESS = ['country_id' => 'GB', 'region_id' => null, 'region' => 'Kent', 'postcode' => 'CT1 1AA'];

    /**
     * @return array<string, array{string, float}>
     */
    private function segments(int $quoteId): array
    {
        $segments = [];
        $totals = $this->objectManager->create(CartTotalRepositoryInterface::class)->get($quoteId);
        foreach ($totals->getTotalSegments() as $segment) {
            $segments[$segment->getCode()] = [(string)$segment->getTitle(), (float)$segment->getValue()];
        }

        return $segments;
    }

    public function testChargesDutiesOnceAndSavesThemWithTheOrder(): void
    {
        $quote = $this->collectCart();

        $this->assertEquals(124, $quote->getGrandTotal());
        $this->assertEquals(['Import duties & taxes', 34], $this->segments((int)$quote->getId())['dutify']);

        $line = $this->client->requests[0]['line_items'][0];
        $this->assertSame((string)$quote->getAllVisibleItems()[0]->getId(), $line['external_id']);
        $this->assertSame(
            ['40.0000', 2, 'CN', '4202.92', 'US'],
            [
                $line['unit_price'], $line['quantity'], $line['origin_country_code'],
                $line['product_classification_hs'], $line['product_classification_hs_country_code'],
            ]
        );
        $this->assertSame('10.0000', $this->client->requests[0]['shipping_cost']);
        $this->assertSame('GB', $this->client->requests[0]['import_country_code']);

        $order = $this->placeOrder($quote);
        $this->assertCount(1, $this->client->requests, 'A whole checkout must use one credit');
        $this->assertEquals(124, $order->getGrandTotal());
        $this->assertEquals(34, $order->getData('base_dutify_amount'));
        $this->assertSame('ddp', $order->getData('dutify_mode'));
        $this->assertSame('9001', $order->getData('dutify_calculation_id'));
        $this->assertSame('4202.92', $order->getAllItems()[0]->getData('dutify_hs_code'));
        $this->assertSame(
            [8.0, 18.0, 5.0, 3.0],
            array_map('floatval', array_values(array_intersect_key(
                json_decode($order->getData('dutify_breakdown'), true),
                array_flip(['duty', 'sales_tax', 'additional_tax', 'handling'])
            )))
        );
    }

    public function testSavedResultSurvivesACacheFlush(): void
    {
        $this->collectCart();
        $this->objectManager->get(CacheInterface::class)->clean([LandedCostCache::CACHE_TAG]);
        $this->collectCart();

        $this->assertCount(1, $this->client->requests);
    }

    public function testDduIsShownButNotCharged(): void
    {
        $this->config(['dutify/checkout/mode' => 'ddu']);
        $quote = $this->collectCart();

        $segments = $this->segments((int)$quote->getId());
        $this->assertEquals(90, $quote->getGrandTotal());
        $this->assertEquals(['Import duties & taxes (payable on delivery)', 31], $segments['dutify_ddu']);
        $this->assertArrayNotHasKey('dutify', $segments);

        $order = $this->placeOrder($quote);
        $this->assertEquals(90, $order->getGrandTotal());
        $this->assertSame('ddu', $order->getData('dutify_mode'));
        $this->assertEquals(31, $order->getData('dutify_amount'));
    }

    public function testSeparateHandlingFee(): void
    {
        $this->config(['dutify/checkout/handling_label' => 'Handling']);
        $quote = $this->collectCart();

        $segments = $this->segments((int)$quote->getId());
        $this->assertEquals(['Import duties & taxes', 31], $segments['dutify']);
        $this->assertEquals(['Handling', 3], $segments['dutify_handling']);
        $this->assertEquals(124, $quote->getGrandTotal());
    }

    public function testSkipsShipmentsWithinTheEu(): void
    {
        $this->config(['dutify/calculation/ship_from_country' => 'DE']);
        $cart = $this->objectManager->get(CartRepositoryInterface::class)->get($this->fixtures->get('cart')->getId());
        $cart->getShippingAddress()->setCountryId('FR')->save();
        $this->assertEquals(90, $this->collectCart()->getGrandTotal());
        $this->assertSame([], $this->client->requests);

        $cart->getShippingAddress()->setCountryId('GB')->save();
        $this->assertEquals(124, $this->collectCart()->getGrandTotal());
        $this->assertSame('DE', $this->client->requests[0]['export_country_code']);
    }

    #[
        DataFixture(CartRule::class, [
            'simple_action' => 'by_percent',
            'discount_amount' => 10,
            'apply_to_shipping' => 1,
        ]),
        DataFixture(ProductFixture::class, ['price' => 40], 'product'),
        DataFixture(GuestCart::class, as: 'cart'),
        DataFixture(AddProductToCart::class, ['cart_id' => '$cart.id$', 'product_id' => '$product.id$', 'qty' => 2]),
        DataFixture(SetBillingAddress::class, ['cart_id' => '$cart.id$']),
        DataFixture(SetShippingAddress::class, ['cart_id' => '$cart.id$', 'address' => self::ADDRESS]),
        DataFixture(SetDeliveryMethod::class, ['cart_id' => '$cart.id$'])
    ]
    public function testSendsPricesAfterDiscounts(): void
    {
        $quote = $this->collectCart();

        $this->assertSame('36.0000', $this->client->requests[0]['line_items'][0]['unit_price']);
        $this->assertSame('9.0000', $this->client->requests[0]['shipping_cost']);
        // 72.00 goods, 9.00 shipping, and 7.20 + 16.20 + 5.00 + 3.00 duties.
        $this->assertEquals(112.4, $quote->getGrandTotal());
    }

    #[
        DataFixture(ProductFixture::class, ['price' => 40], 'product'),
        DataFixture(GuestCart::class, as: 'cart2'),
        DataFixture(AddProductToCart::class, ['cart_id' => '$cart2.id$', 'product_id' => '$product.id$', 'qty' => 2]),
        DataFixture(SetGuestEmail::class, ['cart_id' => '$cart2.id$'])
    ]
    public function testCartPageThenCheckoutUsesOneCredit(): void
    {
        $cartId = (int)$this->fixtures->get('cart2')->getId();
        $repository = $this->objectManager->get(CartRepositoryInterface::class);
        $nextRequest = static fn () => $repository->_resetState();
        $addresses = $this->objectManager->get(AddressInterfaceFactory::class);
        $rates = $this->objectManager->create(ShipmentEstimationInterface::class);

        // Cart page: the shopper picks a country and a shipping method.
        $nextRequest();
        $estimate = $addresses->create()->setCountryId('GB');
        $this->assertNotEmpty($rates->estimateByExtendedAddress($cartId, $estimate));
        $nextRequest();
        $information = $this->objectManager->get(TotalsInformationInterfaceFactory::class)->create()
            ->setAddress($addresses->create()->setCountryId('GB'))
            ->setShippingCarrierCode('flatrate')
            ->setShippingMethodCode('flatrate');
        $this->objectManager->create(TotalsInformationManagementInterface::class)->calculate($cartId, $information);
        $nextRequest();
        $repository->get($cartId)->setTotalsCollectedFlag(false)->collectTotals();
        $this->assertCount(0, $this->client->requests, 'The cart page must not use credits');

        // Checkout: rates for the typed address, then the shipping step, then the order.
        // Not cloned: a cloned address carries an empty ID, which makes Magento save a second one.
        $address = static fn () => $addresses->create()->setFirstname('A')->setLastname('B')
            ->setStreet(['1 High St'])->setCity('Kent')->setPostcode('CT1 1AA')->setTelephone('1')->setCountryId('GB');
        $nextRequest();
        $rates->estimateByExtendedAddress($cartId, $address());
        $nextRequest();
        $shipping = $this->objectManager->get(ShippingInformationInterfaceFactory::class)->create()
            ->setShippingAddress($address())
            ->setBillingAddress($address())
            ->setShippingCarrierCode('flatrate')
            ->setShippingMethodCode('flatrate');
        $details = $this->objectManager->create(ShippingInformationManagementInterface::class)
            ->saveAddressInformation($cartId, $shipping);
        $this->assertEquals(124, $details->getTotals()->getBaseGrandTotal());
        $nextRequest();
        $orderId = $this->objectManager->create(PaymentInformationManagementInterface::class)
            ->savePaymentInformationAndPlaceOrder(
                $cartId,
                $this->objectManager->get(PaymentInterfaceFactory::class)->create()->setMethod('checkmo')
            );

        $this->assertEquals(124, $this->loadOrder((int)$orderId)->getGrandTotal());
        $this->assertCount(1, $this->client->requests);
    }

    public function testConvertsToTheDisplayCurrency(): void
    {
        $this->objectManager->create(Currency::class)->saveRates(['USD' => ['EUR' => 0.5]]);
        $this->config(['currency/options/allow' => 'USD,EUR']);
        $store = $this->objectManager->get(StoreManagerInterface::class)->getStore();
        $store->setCurrentCurrencyCode('EUR');
        $store->unsetData('current_currency');
        try {
            $quote = $this->collectCart();
        } finally {
            $store->setCurrentCurrencyCode('USD');
            $store->unsetData('current_currency');
        }

        $this->assertSame('EUR', $quote->getQuoteCurrencyCode());
        $this->assertSame(['USD'], $this->client->currencies);
        $address = $quote->getShippingAddress();
        $this->assertEquals([34, 17], [$address->getData('base_dutify_amount'), $address->getData('dutify_amount')]);
        $this->assertEquals([124, 62], [$quote->getBaseGrandTotal(), $quote->getGrandTotal()]);
    }

    public function testFailureLeavesTheOrderWithoutDuties(): void
    {
        $this->client->failure = new ApiException(__('down'), 503);
        $quote = $this->collectCart();
        $order = $this->placeOrder($quote);

        $this->assertCount(1, $this->client->requests, 'An outage must not slow down every step');
        $this->assertEquals(90, $order->getGrandTotal());
        $this->assertSame('failed', $order->getData('dutify_status'));
    }

    public function testFailureCanStopTheOrder(): void
    {
        $this->config(['dutify/checkout/on_failure' => 'block']);
        $this->client->failure = new ApiException(__('Unsupported country'), 422);
        $quote = $this->collectCart();

        $this->expectException(DutiesException::class);
        $this->expectExceptionMessage('Please contact us');
        $this->placeOrder($quote);
    }

    public function testDutiesTheShopperHasNotSeenAreAnnouncedFirst(): void
    {
        $this->client->failure = new ApiException(__('down'), 503);
        $this->assertEquals(90, $this->collectCart()->getGrandTotal());

        // Dutify is back when the shopper places the order.
        $this->client->failure = null;
        $this->objectManager->get(CacheInterface::class)->clean([LandedCostCache::CACHE_TAG]);
        $quote = $this->collectCart();
        try {
            $this->placeOrder($quote);
            $this->fail('The first attempt must be refused');
        } catch (DutiesException $e) {
            $this->assertStringContainsString('34.00', $e->getMessage());
        }

        $order = $this->placeOrder($this->collectCart());
        $this->assertEquals(124, $order->getGrandTotal());
    }

    public function testSwitchingTheModuleOffRemovesDuties(): void
    {
        $this->collectCart();
        $this->config(['dutify/general/enabled' => '0']);
        $quote = $this->collectCart();

        $this->assertEquals(90, $quote->getGrandTotal());
        $order = $this->placeOrder($quote);
        $this->assertNull($order->getData('dutify_mode'));
        $this->assertNull($order->getData('dutify_breakdown'));
    }

    public function testCartPageEstimatesFollowTheSetting(): void
    {
        $quoteId = (int)$this->fixtures->get('cart')->getId();
        $information = $this->objectManager->get(TotalsInformationInterfaceFactory::class)->create();
        $information->setAddress($this->collectCart()->getShippingAddress());
        $information->setShippingCarrierCode('flatrate')->setShippingMethodCode('flatrate');
        $service = $this->objectManager->create(TotalsInformationManagementInterface::class);

        $this->assertEquals(90, $service->calculate($quoteId, $information)->getBaseGrandTotal());

        $this->config(['dutify/calculation/calculate_on_cart' => '1']);
        $this->assertEquals(124, $service->calculate($quoteId, $information)->getBaseGrandTotal());
    }

    #[
        DataFixture(ProductFixture::class, [
            'price' => 40,
            'custom_attributes' => [['attribute_code' => 'dutify_hs_code', 'value' => 'CHILD']],
        ], 'child'),
        DataFixture(AttributeFixture::class, as: 'attribute'),
        DataFixture(
            ConfigurableFixture::class,
            ['_options' => ['$attribute$'], '_links' => ['$child$']],
            'configurable'
        ),
        DataFixture(GuestCart::class, as: 'cart2'),
        DataFixture(AddConfigurableToCart::class, [
            'cart_id' => '$cart2.id$',
            'product_id' => '$configurable.id$',
            'child_product_id' => '$child.id$',
            'qty' => 2,
        ]),
        DataFixture(SetBillingAddress::class, ['cart_id' => '$cart2.id$']),
        DataFixture(SetShippingAddress::class, ['cart_id' => '$cart2.id$', 'address' => self::ADDRESS]),
        DataFixture(SetDeliveryMethod::class, ['cart_id' => '$cart2.id$'])
    ]
    public function testConfigurableProduct(): void
    {
        $quote = $this->collectCart('cart2');

        $lines = $this->client->requests[0]['line_items'];
        $this->assertCount(1, $lines);
        $this->assertSame(
            ['40.0000', 2, 'CHILD'],
            [$lines[0]['unit_price'], $lines[0]['quantity'], $lines[0]['product_classification_hs']]
        );
        $this->assertSame('CHILD', $quote->getAllVisibleItems()[0]->getData('dutify_hs_code'));
        $this->assertEquals(124, $quote->getGrandTotal());
    }
}
