<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Test\Unit\Model\Calculation;

use Dutify\LandedCost\Model\Calculation\Request;
use Dutify\LandedCost\Model\Calculation\RequestBuilder;
use Dutify\LandedCost\Model\Config;
use Dutify\LandedCost\Test\Unit\ItemBuilderTrait;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Quote\Model\Quote\Address\Item as AddressItem;
use Magento\Quote\Model\Quote\Item;
use Magento\Quote\Model\Quote\Item\Option;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class RequestBuilderTest extends TestCase
{
    use ItemBuilderTrait;

    /**
     * @param Item[]|AddressItem[] $items
     * @param array<string, mixed> $address
     */
    private function build(
        array $items,
        bool $preferential = false,
        ?int $quoteId = 7,
        array $address = []
    ): ?Request {
        $config = $this->createMock(Config::class);
        $config->method('getShipFromCountry')->with(1)->willReturn('US');
        $config->method('getTransportMode')->with('flatrate_flatrate', 1)->willReturn('courier');
        $config->method('isPreferentialRatesUsed')->with(1)->willReturn($preferential);

        $resource = $this->createMock(ProductResource::class);
        $resource->method('getAttributeRawValue')->willReturnCallback(
            static fn ($id, $code, $store) => [
                '55|dutify_hs_code|1' => '6109.10',
                '55|country_of_manufacture|1' => 'IN',
                // Magento returns an empty array for a product without a value.
                '55|dutify_hs_country|1' => [],
            ][$id . '|' . $code . '|' . $store] ?? false
        );

        return (new RequestBuilder($config, $resource))
            ->build($this->quote($quoteId), $this->address($address), $items, 12.5);
    }

    public function testBuildsTheRequest(): void
    {
        $product = $this->product([
            'country_of_manufacture' => 'cn',
            'dutify_hs_code' => ' 4202.92 ',
            'dutify_hs_country' => 'US',
            'dutify_classification_id' => '99',
        ]);
        $request = $this->build([$this->item($product, ['qty' => 2, 'base_row_total' => 68])], true);

        $this->assertSame([
            'export_country_code' => 'US',
            'import_country_code' => 'CA',
            'import_state_code' => 'ON',
            'input_currency_code' => 'USD',
            'description' => 'Main - Magento',
            'external_reference' => 'magento:default:7',
            'shipping_cost' => '12.5000',
            'mode_of_transport' => 'courier',
            'line_items' => [[
                'external_id' => '11',
                'product_title' => 'Bag',
                'unit_price' => '34.0000',
                'quantity' => 2,
                'certificate_of_origin' => true,
                'origin_country_code' => 'CN',
                'product_classification_id' => '99',
                'product_classification_hs' => '4202.92',
                'product_classification_hs_country_code' => 'US',
            ]],
        ], $request->payload);
        $this->assertSame('USD', $request->currencyCode);
    }

    public function testLeavesOutUnknownCustomsData(): void
    {
        $request = $this->build([$this->item($this->product(), ['base_row_total' => 5])]);

        $this->assertSame(
            ['external_id', 'product_title', 'unit_price', 'quantity', 'certificate_of_origin'],
            array_keys($request->payload['line_items'][0])
        );
        $this->assertFalse($request->payload['line_items'][0]['certificate_of_origin']);
    }

    public function testTypedRegionNamesAreNotSent(): void
    {
        $item = $this->item($this->product(), ['base_row_total' => 5]);
        $request = $this->build([$item], false, 7, ['region_id' => null]);

        $this->assertSame('', $request->payload['import_state_code']);
    }

    public function testLoadsCustomsDataMissingFromGroupedProducts(): void
    {
        $option = $this->getMockBuilder(Option::class)->disableOriginalConstructor()->onlyMethods([])->getMock();
        $option->setData('value', 'grouped');
        $item = $this->getMockBuilder(Item::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getProduct', 'getOptionByCode'])
            ->getMock();
        $product = $this->product(['entity_id' => 55, 'id' => 55, 'dutify_exempt' => '0']);
        $item->method('getProduct')->willReturn($product);
        $item->method('getOptionByCode')->willReturnMap([['product_type', $option]]);
        $data = ['id' => 11, 'store_id' => 1, 'name' => 'Shirt', 'qty' => 1, 'base_row_total' => 5];
        foreach ($data as $key => $value) {
            $item->setData($key, $value);
        }

        $line = $this->build([$item])->payload['line_items'][0];
        $this->assertSame('6109.10', $line['product_classification_hs']);
        $this->assertSame('IN', $line['origin_country_code']);
        $this->assertArrayNotHasKey('product_classification_hs_country_code', $line);
    }

    public function testUsesThePriceAfterDiscountWithoutTax(): void
    {
        // Two items at 60.00 including 20% tax, with 12.00 off including tax: 90.00 net remains.
        $item = $this->item($this->product(), [
            'qty' => 2,
            'base_row_total' => 100,
            'base_discount_amount' => 12,
            'base_discount_tax_compensation_amount' => 2,
        ]);

        $this->assertSame('45.0000', $this->build([$item])->payload['line_items'][0]['unit_price']);
    }

    public function testPriceIsNeverNegative(): void
    {
        $item = $this->item($this->product(), ['base_row_total' => 10, 'base_discount_amount' => 10.01]);

        $this->assertSame('0.0000', $this->build([$item])->payload['line_items'][0]['unit_price']);
    }

    public function testConfigurableTakesCustomsDataFromTheChildAndPriceFromTheParent(): void
    {
        $parentProduct = $this->product(
            ['dutify_hs_code' => 'PARENT', 'country_of_manufacture' => 'IT'],
            'configurable'
        );
        $parent = $this->item($parentProduct, ['id' => 20, 'name' => 'Jacket', 'qty' => 3, 'base_row_total' => 90]);
        $child = $this->item(
            $this->product(['dutify_hs_code' => 'CHILD']),
            ['id' => 21, 'name' => 'Jacket-XS', 'base_row_total' => 0],
            $parent
        );

        $request = $this->build([$parent, $child]);
        $this->assertCount(1, $request->payload['line_items']);
        $line = $request->payload['line_items'][0];
        $this->assertSame(['20', 'Jacket', '30.0000', 3], [
            $line['external_id'], $line['product_title'], $line['unit_price'], $line['quantity'],
        ]);
        $this->assertSame('CHILD', $line['product_classification_hs']);
        $this->assertSame('IT', $line['origin_country_code'], 'Missing child data falls back to the parent');
        $this->assertSame([$parent], $request->items);
    }

    public function testDynamicBundleSendsItsChildren(): void
    {
        $bundle = $this->item(
            $this->product(['price_type' => 0, 'dutify_hs_code' => 'BUNDLE'], 'bundle'),
            ['id' => 30, 'qty' => 2, 'base_row_total' => 100]
        );
        $first = $this->item(
            $this->product(['dutify_hs_code' => 'A']),
            ['id' => 31, 'qty' => 3, 'base_row_total' => 60],
            $bundle
        );
        $second = $this->item($this->product(), ['id' => 32, 'qty' => 1, 'base_row_total' => 40], $bundle);

        $lines = $this->build([$bundle, $first, $second])->payload['line_items'];
        $this->assertSame([['31', '10.0000', 6], ['32', '20.0000', 2]], array_map(
            static fn (array $line) => [$line['external_id'], $line['unit_price'], $line['quantity']],
            $lines
        ));
        $this->assertSame('A', $lines[0]['product_classification_hs']);
        $this->assertArrayNotHasKey('product_classification_hs', $lines[1], 'A bundle code does not fit its parts');
    }

    public function testFixedPriceBundleIsOneLine(): void
    {
        $bundle = $this->item(
            $this->product(['price_type' => 1, 'dutify_hs_code' => 'BUNDLE'], 'bundle'),
            ['id' => 30, 'base_row_total' => 100]
        );
        $child = $this->item($this->product(['dutify_hs_code' => 'A']), ['id' => 31, 'base_row_total' => 0], $bundle);

        $lines = $this->build([$bundle, $child])->payload['line_items'];
        $this->assertCount(1, $lines);
        $this->assertSame('100.0000', $lines[0]['unit_price']);
        $this->assertSame('BUNDLE', $lines[0]['product_classification_hs']);
    }

    public function testExemptBundleExemptsItsChildren(): void
    {
        $bundle = $this->item(
            $this->product(['price_type' => 0, 'dutify_exempt' => '1'], 'bundle'),
            ['base_row_total' => 100]
        );
        $child = $this->item($this->product(), ['base_row_total' => 100], $bundle);

        $this->assertNull($this->build([$bundle, $child]));
    }

    public function testFractionalQuantityIsSentAsOneUnit(): void
    {
        $item = $this->item($this->product(), ['qty' => 1.5, 'base_row_total' => 30]);
        $line = $this->build([$item])->payload['line_items'][0];

        $this->assertSame(1, $line['quantity']);
        $this->assertSame('30.0000', $line['unit_price']);
    }

    public function testSkipsVirtualAndExemptItems(): void
    {
        $virtual = $this->item($this->product([], 'virtual'), ['base_row_total' => 5]);
        $exempt = $this->item($this->product(['dutify_exempt' => '1']), ['base_row_total' => 5]);
        $configurable = $this->item($this->product(['dutify_exempt' => '1'], 'configurable'), ['base_row_total' => 5]);
        $child = $this->item($this->product(['dutify_exempt' => '0']), [], $configurable);

        $this->assertNull($this->build([$virtual, $exempt, $configurable, $child]));

        $taxed = $this->item($this->product(), ['id' => 12, 'base_row_total' => 5]);
        $request = $this->build([$virtual, $exempt, $taxed]);
        $this->assertCount(1, $request->payload['line_items']);
        $this->assertSame([$taxed], $request->items, 'Items must line up with the line positions');
    }

    public function testNothingToSendForAnEmptyShipment(): void
    {
        $this->assertNull($this->build([]));
    }

    public function testUnsavedAndSavedCartsShareAFingerprint(): void
    {
        $data = ['base_row_total' => 5];
        $unsaved = $this->build([$this->item($this->product(), ['id' => null] + $data)], false, null);
        $saved = $this->build([$this->item($this->product(), ['id' => 44] + $data)]);
        $other = $this->build([$this->item($this->product(), ['id' => 44, 'base_row_total' => 6])]);

        $this->assertSame('line-0', $unsaved->payload['line_items'][0]['external_id']);
        $this->assertSame($unsaved->getFingerprint(), $saved->getFingerprint());
        $this->assertNotSame($saved->getFingerprint(), $other->getFingerprint());
    }

    public function testMultishippingItemsUseTheQuoteItemId(): void
    {
        $item = $this->getMockBuilder(AddressItem::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getProduct'])
            ->getMock();
        $item->method('getProduct')->willReturn($this->product());
        foreach (['id' => 900, 'quote_item_id' => 11, 'name' => 'Bag', 'qty' => 1, 'base_row_total' => 5] as $k => $v) {
            $item->setData($k, $v);
        }

        $this->assertSame('11', $this->build([$item])->payload['line_items'][0]['external_id']);
    }
}
