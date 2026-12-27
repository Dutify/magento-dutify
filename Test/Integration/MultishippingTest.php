<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Test\Integration;

use Magento\Checkout\Model\Session;
use Magento\Multishipping\Model\Checkout\Type\Multishipping;
use Magento\Quote\Model\Quote;
use Magento\Sales\Model\ResourceModel\Order\CollectionFactory;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DbIsolation;

/**
 * One cart sent from Germany to two addresses in the United States.
 */
class MultishippingTest extends IntegrationTestCase
{
    #[
        AppArea('frontend'),
        DbIsolation(true),
        DataFixture('Magento/Multishipping/Fixtures/quote_with_split_items.php')
    ]
    public function testEachOrderGetsItsOwnDutiesAndHsCodes(): void
    {
        $this->config(['dutify/calculation/ship_from_country' => 'DE']);
        $quote = $this->objectManager->create(Quote::class)->load('multishipping_quote_id', 'reserved_order_id');
        // Send the first product to the second address as well.
        $addresses = $quote->getAllShippingAddresses();
        $product = $addresses[0]->getAllItems()[0]->getSku();
        $addresses[1]->addItem($quote->getAllItems()[0], 1);
        $quote->setTotalsCollectedFlag(false)->collectTotals()->save();
        $this->objectManager->get(Session::class)->replaceQuote($quote);

        $this->objectManager->create(Multishipping::class)->createOrders();

        $this->assertSame(['CA', 'CO'], array_column($this->client->requests, 'import_state_code'));
        $orders = array_values(
            $this->objectManager->get(CollectionFactory::class)->create()
                ->addFieldToFilter('quote_id', $quote->getId())->setOrder('entity_id', 'ASC')->getItems()
        );
        $this->assertCount(3, $orders);

        // Duty, import tax, charges and handling for 10.00 and for 30.00 of goods, each with 5.00 shipping:
        // 1.00 + 3.00 + 5.00 + 3.00 and 3.00 + 7.00 + 5.00 + 3.00.
        $this->assertEquals([12, 18, 0], array_map(
            static fn ($order) => (float)$order->getData('base_dutify_amount'),
            $orders
        ));
        $this->assertEquals([27, 53, 5], array_map(static fn ($order) => $order->getBaseGrandTotal(), $orders));
        $this->assertNull($orders[2]->getData('dutify_status'), 'Virtual items have no duties');

        $codes = [];
        foreach ([$orders[0], $orders[1]] as $order) {
            foreach ($order->getAllItems() as $item) {
                if ($item->getSku() === $product) {
                    $codes[] = substr((string)$item->getData('dutify_hs_code'), 0, 7);
                }
            }
        }
        $this->assertSame(['HS-USCA', 'HS-USCO'], $codes);
    }
}
