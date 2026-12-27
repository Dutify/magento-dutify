<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Test\Unit;

use Magento\Catalog\Model\Product;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Quote\Model\Quote\Address\Rate;
use Magento\Quote\Model\Quote\Item;
use Magento\Store\Model\Store;

/**
 * Builds quote objects that keep Magento's own item logic, such as quantities and parent links.
 */
trait ItemBuilderTrait
{
    /**
     * Product with the given attribute values.
     *
     * @param array<string, mixed> $data
     * @param string $type
     * @return Product
     */
    private function product(array $data = [], string $type = 'simple'): Product
    {
        $product = $this->getMockBuilder(Product::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isVirtual', 'getTypeId'])
            ->getMock();
        $product->method('isVirtual')->willReturn(in_array($type, ['virtual', 'downloadable'], true));
        $product->method('getTypeId')->willReturn($type);
        foreach ($data as $key => $value) {
            $product->setData($key, $value);
        }

        return $product;
    }

    /**
     * Quote item. Data keys are raw column names.
     *
     * @param Product $product
     * @param array<string, mixed> $data
     * @param Item|null $parent
     * @return Item
     */
    private function item(Product $product, array $data, ?Item $parent = null): Item
    {
        $item = $this->getMockBuilder(Item::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getProduct'])
            ->getMock();
        $item->method('getProduct')->willReturn($product);
        foreach ($data + ['id' => 11, 'name' => 'Bag', 'qty' => 1] as $key => $value) {
            $item->setData($key, $value);
        }
        if ($parent !== null) {
            $item->setParentItem($parent);
        }

        return $item;
    }

    /**
     * Complete shipping address, for which only the flat rate method has a rate.
     *
     * @param array<string, mixed> $data
     * @param Item[] $items
     * @return Address
     */
    private function address(array $data = [], array $items = []): Address
    {
        $address = $this->getMockBuilder(Address::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getRegionCode', 'getRegionId', 'getShippingRateByCode', 'getAllItems'])
            ->getMock();
        $address->method('getRegionCode')->willReturn('ON');
        $address->method('getRegionId')->willReturn(array_key_exists('region_id', $data) ? $data['region_id'] : 74);
        $address->method('getAllItems')->willReturn($items);
        $rate = $this->createMock(Rate::class);
        $address->method('getShippingRateByCode')->willReturnCallback(
            static fn ($code) => $code === 'flatrate_flatrate' ? $rate : false
        );
        $data += [
            'address_type' => 'shipping',
            'country_id' => 'CA',
            'street' => '1 Test St',
            'shipping_method' => 'flatrate_flatrate',
        ];
        foreach ($data as $key => $value) {
            $address->setData($key, $value);
        }

        return $address;
    }

    /**
     * Quote in store 1 with base currency USD.
     *
     * @param int|null $id
     * @return Quote
     */
    private function quote(?int $id = 7): Quote
    {
        $store = $this->createMock(Store::class);
        $store->method('getBaseCurrencyCode')->willReturn('USD');
        $store->method('getName')->willReturn('Main');
        $store->method('getCode')->willReturn('default');

        $quote = $this->getMockBuilder(Quote::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getStore', 'getStoreId', 'getItemById'])
            ->getMock();
        $quote->method('getStore')->willReturn($store);
        $quote->method('getStoreId')->willReturn(1);
        $quote->setData('id', $id);
        $quote->setData('entity_id', $id);

        return $quote;
    }
}
