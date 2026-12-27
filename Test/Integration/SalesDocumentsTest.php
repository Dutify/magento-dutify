<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Test\Integration;

use Dutify\LandedCost\Plugin\UseAdminRefundInput;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Checkout\Test\Fixture\SetBillingAddress;
use Magento\Checkout\Test\Fixture\SetDeliveryMethod;
use Magento\Checkout\Test\Fixture\SetGuestEmail;
use Magento\Checkout\Test\Fixture\SetPaymentMethod;
use Magento\Checkout\Test\Fixture\SetShippingAddress;
use Magento\Framework\App\Area;
use Magento\Framework\DB\Transaction;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Registry;
use Magento\Quote\Test\Fixture\AddProductToCart;
use Magento\Quote\Test\Fixture\GuestCart;
use Magento\Sales\Api\CreditmemoManagementInterface;
use Magento\Sales\Api\CreditmemoRepositoryInterface;
use Magento\Sales\Api\Data\CreditmemoCreationArgumentsExtensionInterfaceFactory;
use Magento\Sales\Api\Data\CreditmemoCreationArgumentsInterfaceFactory;
use Magento\Sales\Api\Data\CreditmemoItemCreationInterfaceFactory;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Api\RefundOrderInterface;
use Magento\Sales\Controller\Adminhtml\Order\CreditmemoLoader;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Creditmemo;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Service\InvoiceService;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DbIsolation;

/**
 * Invoices and refunds an order of two items at 40.00, 10.00 shipping, 31.00 duties and 3.00 handling.
 */
#[
    DbIsolation(true),
    DataFixture(ProductFixture::class, ['price' => 40], 'product'),
    DataFixture(GuestCart::class, as: 'cart'),
    DataFixture(AddProductToCart::class, ['cart_id' => '$cart.id$', 'product_id' => '$product.id$', 'qty' => 2]),
    DataFixture(SetGuestEmail::class, ['cart_id' => '$cart.id$']),
    DataFixture(SetBillingAddress::class, ['cart_id' => '$cart.id$']),
    DataFixture(SetShippingAddress::class, [
        'cart_id' => '$cart.id$',
        'address' => ['country_id' => 'GB', 'region_id' => null, 'region' => 'Kent', 'postcode' => 'CT1 1AA'],
    ]),
    DataFixture(SetDeliveryMethod::class, ['cart_id' => '$cart.id$']),
    DataFixture(SetPaymentMethod::class, ['cart_id' => '$cart.id$'])
]
class SalesDocumentsTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->config(['dutify/checkout/handling_label' => 'Handling']);
    }

    private function invoice(Order $order, float $qty): Invoice
    {
        $invoice = $this->objectManager->create(InvoiceService::class)
            ->prepareInvoice($order, [$order->getAllItems()[0]->getId() => $qty]);
        $invoice->setRequestedCaptureCase(Invoice::CAPTURE_OFFLINE);
        $invoice->register();
        $order->setIsInProcess(true);
        $this->objectManager->create(Transaction::class)->addObject($invoice)->addObject($order)->save();

        return $invoice;
    }

    /**
     * Open or submit the admin credit memo form.
     *
     * @param array<string, mixed> $input
     */
    private function creditmemo(Order $order, array $input): Creditmemo
    {
        $this->objectManager->get(Registry::class)->unregister('current_creditmemo');
        $loader = $this->objectManager->create(CreditmemoLoader::class);
        $loader->setOrderId($order->getId())->setCreditmemo($input);

        return $loader->load();
    }

    /**
     * Refund through the API and load the credit memo from the database.
     *
     * @param array<int, float> $quantities Quantity by order item ID, or nothing for all items
     */
    private function refundByApi(
        Order $order,
        array $quantities = [],
        ?float $duties = null,
        float $shipping = 0.0,
        float $adjustment = 0.0
    ): Creditmemo {
        $items = [];
        foreach ($quantities as $itemId => $quantity) {
            $items[] = $this->objectManager->get(CreditmemoItemCreationInterfaceFactory::class)->create()
                ->setOrderItemId($itemId)->setQty($quantity);
        }
        $arguments = $this->objectManager->get(CreditmemoCreationArgumentsInterfaceFactory::class)->create()
            ->setShippingAmount($shipping)->setAdjustmentPositive($adjustment)->setAdjustmentNegative(0);
        if ($duties !== null) {
            $arguments->setExtensionAttributes(
                $this->objectManager->get(CreditmemoCreationArgumentsExtensionInterfaceFactory::class)->create()
                    ->setBaseDutifyRefund($duties)
            );
        }
        // The repository still holds the order as it was before the invoice.
        $this->objectManager->get(OrderRepositoryInterface::class)->_resetState();
        $id = $this->objectManager->create(RefundOrderInterface::class)
            ->execute($order->getId(), $items, false, false, null, $arguments);

        return $this->objectManager->create(CreditmemoRepositoryInterface::class)->get($id);
    }

    private function invoicedOrder(): Order
    {
        $order = $this->placeOrder($this->collectCart());
        $this->invoice($order, 2);

        return $this->loadOrder((int)$order->getId());
    }

    /**
     * @return float[]
     */
    private function amounts(Invoice|Creditmemo $document): array
    {
        return array_map('floatval', [
            $document->getBaseGrandTotal(),
            $document->getData('base_dutify_amount'),
            $document->getData('base_dutify_handling_amount'),
        ]);
    }

    #[AppArea(Area::AREA_ADMINHTML)]
    public function testDutiesAreInvoicedOnceAndFullyRefunded(): void
    {
        $order = $this->placeOrder($this->collectCart());
        $this->assertEquals(124, $order->getBaseGrandTotal());

        $this->assertSame([84.0, 31.0, 3.0], $this->amounts($this->invoice($order, 1)));
        $order = $this->loadOrder((int)$order->getId());
        $this->assertSame([40.0, 0.0, 0.0], $this->amounts($this->invoice($order, 1)));

        $order = $this->loadOrder((int)$order->getId());
        $this->assertEquals(0, $order->getBaseTotalDue());
        $creditmemo = $this->creditmemo($order, []);
        $this->assertSame([124.0, 31.0, 3.0], $this->amounts($creditmemo));

        $this->objectManager->create(CreditmemoManagementInterface::class)->refund($creditmemo, true);
        $order = $this->loadOrder((int)$order->getId());
        $this->assertEquals(124, $order->getBaseTotalRefunded());
        $this->assertSame(Order::STATE_CLOSED, $order->getState());
    }

    #[AppArea(Area::AREA_ADMINHTML)]
    public function testDutiesCanBeRefundedInParts(): void
    {
        $order = $this->invoicedOrder();
        $itemId = $order->getAllItems()[0]->getId();

        $first = $this->creditmemo($order, [
            'items' => [$itemId => ['qty' => 1]],
            'shipping_amount' => 0,
            UseAdminRefundInput::INPUT => '15.50',
        ]);
        $this->assertSame([55.5, 15.5, 0.0], $this->amounts($first));
        $this->objectManager->create(CreditmemoManagementInterface::class)->refund($first, true);

        $order = $this->loadOrder((int)$order->getId());
        $rest = $this->creditmemo($order, []);
        $this->assertSame([68.5, 15.5, 3.0], $this->amounts($rest));

        $this->expectException(LocalizedException::class);
        $this->creditmemo($order, [UseAdminRefundInput::INPUT => '18.51']);
    }

    public function testApiGoodwillRefundLeavesDutiesOut(): void
    {
        $order = $this->invoicedOrder();
        $itemId = (int)$order->getAllItems()[0]->getId();

        $this->assertSame([5.0, 0.0, 0.0], $this->amounts($this->refundByApi($order, [$itemId => 0], null, 0, 5)));
    }

    public function testApiPartialRefundsAddDutiesWithTheLastItem(): void
    {
        $order = $this->invoicedOrder();
        $itemId = (int)$order->getAllItems()[0]->getId();

        $this->assertSame([40.0, 0.0, 0.0], $this->amounts($this->refundByApi($order, [$itemId => 1])));
        $order = $this->loadOrder((int)$order->getId());
        $this->assertSame([84.0, 31.0, 3.0], $this->amounts($this->refundByApi($order, [$itemId => 1], null, 10)));
    }

    public function testApiFullRefundIncludesEverything(): void
    {
        $order = $this->invoicedOrder();

        $this->assertSame([124.0, 31.0, 3.0], $this->amounts($this->refundByApi($order, [], null, 10)));
        $this->assertSame(Order::STATE_CLOSED, $this->loadOrder((int)$order->getId())->getState());
    }

    public function testApiUsesTheRequestedDutiesUpToWhatIsLeft(): void
    {
        $order = $this->invoicedOrder();
        $itemId = (int)$order->getAllItems()[0]->getId();

        $this->assertSame([60.0, 20.0, 0.0], $this->amounts($this->refundByApi($order, [$itemId => 1], 20.0)));

        $order = $this->loadOrder((int)$order->getId());
        $this->assertSame([10.0, 10.0, 0.0], $this->amounts($this->refundByApi($order, [$itemId => 0], 10.0)));

        $order = $this->loadOrder((int)$order->getId());
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('4.00');
        $this->refundByApi($order, [$itemId => 0], 4.01);
    }

    #[AppArea(Area::AREA_ADMINHTML)]
    public function testDduEstimatesAreNeverInvoiced(): void
    {
        $this->config(['dutify/checkout/mode' => 'ddu']);
        $order = $this->placeOrder($this->collectCart());

        $this->assertSame([90.0, 0.0, 0.0], $this->amounts($this->invoice($order, 2)));
        $order = $this->loadOrder((int)$order->getId());
        $this->assertSame([90.0, 0.0, 0.0], $this->amounts($this->creditmemo($order, [])));
    }
}
