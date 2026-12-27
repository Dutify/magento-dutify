<?php
/**
 * Copyright © Dutify. All rights reserved.
 * See LICENSE.txt for license details.
 */
declare(strict_types=1);

namespace Dutify\LandedCost\Model\Calculation;

use Dutify\LandedCost\Model\Config;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Configuration\Item\Option\OptionInterface;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\GroupedProduct\Model\Product\Type\Grouped;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Quote\Model\Quote\Address\Item as AddressItem;
use Magento\Quote\Model\Quote\Item\AbstractItem;

/**
 * Turns a quote address into a Dutify landed cost request.
 */
class RequestBuilder
{
    private const CUSTOMS_ATTRIBUTES = [
        'country_of_manufacture',
        'dutify_hs_code',
        'dutify_hs_country',
        'dutify_exempt',
        'dutify_classification_id',
    ];

    /**
     * @param Config $config
     * @param ProductResource $productResource
     */
    public function __construct(
        private readonly Config $config,
        private readonly ProductResource $productResource
    ) {
    }

    /**
     * Build the request, or return null when nothing in the shipment is dutiable.
     *
     * @param Quote $quote
     * @param Address $address
     * @param AbstractItem[] $items
     * @param float $baseShippingAmount
     * @return Request|null
     */
    public function build(Quote $quote, Address $address, array $items, float $baseShippingAmount): ?Request
    {
        $storeId = (int)$quote->getStoreId();
        $lines = [];
        $lineItems = [];
        foreach ($this->getDutiableItems($items) as $item) {
            $line = $this->buildLine($item, count($lines), $storeId);
            if ($line !== null) {
                $lines[] = $line;
                $lineItems[] = $item;
            }
        }

        if ($lines === []) {
            return null;
        }

        $store = $quote->getStore();
        $currencyCode = (string)$store->getBaseCurrencyCode();
        $payload = [
            'export_country_code' => $this->config->getShipFromCountry($storeId),
            'import_country_code' => strtoupper((string)$address->getCountryId()),
            // Free text such as "Greater London" is of no use to Dutify and would defeat the cache.
            'import_state_code' => $address->getRegionId() ? (string)$address->getRegionCode() : '',
            'input_currency_code' => $currencyCode,
            'description' => $store->getName() . ' - Magento',
            'external_reference' => sprintf('magento:%s:%s', $store->getCode(), (string)$quote->getId()),
            'shipping_cost' => $this->format($baseShippingAmount),
            'mode_of_transport' => $this->config->getTransportMode((string)$address->getShippingMethod(), $storeId),
            'line_items' => $lines,
        ];

        return new Request($payload, $lineItems, $currencyCode);
    }

    /**
     * Pick the items that carry a price: parents, or the children of dynamically priced bundles.
     *
     * @param AbstractItem[] $items
     * @return AbstractItem[]
     */
    private function getDutiableItems(array $items): array
    {
        $result = [];
        foreach ($items as $item) {
            /** @var AbstractItem|null $parent */
            $parent = $item->getParentItem();
            if ($parent !== null) {
                continue;
            }
            $children = $item->getChildren() ?: [];
            if ($children && $item->isChildrenCalculated()) {
                array_push($result, ...array_values($children));
            } else {
                $result[] = $item;
            }
        }

        return $result;
    }

    /**
     * Build one line item, or return null for exempt and virtual products.
     *
     * @param AbstractItem $item
     * @param int $position
     * @param int $storeId
     * @return array<string,mixed>|null
     */
    private function buildLine(AbstractItem $item, int $position, int $storeId): ?array
    {
        $products = $this->getProducts($item);
        /** @var AbstractItem|null $bundle */
        $bundle = $item->getParentItem();
        if ($products[0]->isVirtual()
            || $this->isExempt($bundle ? [...$products, $bundle->getProduct()] : $products)
        ) {
            return null;
        }

        $quantity = (float)$item->getTotalQty();
        if ($quantity <= 0) {
            return null;
        }

        // Row totals exclude tax. The compensation puts back the tax that Magento counts
        // as part of a discount when catalog prices include tax.
        $netTotal = max(
            0.0,
            (float)$item->getBaseRowTotal()
            - (float)$item->getBaseDiscountAmount()
            + (float)$item->getBaseDiscountTaxCompensationAmount()
        );

        // Dutify only takes whole quantities, so 1.5 kg is sent as one unit at the full price.
        if (floor($quantity) !== $quantity) {
            $quantity = 1.0;
        }

        $line = [
            'external_id' => (string)($this->getQuoteItemId($item) ?: 'line-' . $position),
            'product_title' => (string)$item->getName(),
            'unit_price' => $this->format($netTotal / $quantity),
            'quantity' => (int)$quantity,
            'certificate_of_origin' => $this->config->isPreferentialRatesUsed($storeId),
            'origin_country_code' => strtoupper($this->getAttribute($products, 'country_of_manufacture')),
            'product_classification_id' => $this->getAttribute($products, 'dutify_classification_id'),
            'product_classification_hs' => $this->getAttribute($products, 'dutify_hs_code'),
            'product_classification_hs_country_code' => strtoupper(
                $this->getAttribute($products, 'dutify_hs_country')
            ),
        ];

        // Dutify rejects empty country codes, so leave unknown values out.
        return array_filter($line, static fn ($value) => $value !== '');
    }

    /**
     * Products that describe the item, most specific first.
     *
     * @param AbstractItem $item
     * @return Product[]
     */
    private function getProducts(AbstractItem $item): array
    {
        $product = $item->getProduct();
        /** @var OptionInterface|null $option */
        $option = $item->getOptionByCode('product_type');
        if ($option?->getValue() === Grouped::TYPE_CODE) {
            $this->loadCustomsData($product, (int)$item->getStoreId());
        }

        $products = [$product];
        $children = $item->getChildren() ?: [];
        if ($children && $item->getProductType() === Configurable::TYPE_CODE) {
            array_unshift($products, reset($children)->getProduct());
        }

        return $products;
    }

    /**
     * Load the attributes that Magento leaves out when a grouped product is added to the cart.
     *
     * @param Product $product
     * @param int $storeId
     * @return void
     */
    private function loadCustomsData(Product $product, int $storeId): void
    {
        foreach (self::CUSTOMS_ATTRIBUTES as $code) {
            if (!$product->hasData($code)) {
                $value = $this->productResource->getAttributeRawValue((int)$product->getId(), $code, $storeId);
                $product->setData($code, is_array($value) || $value === false ? null : $value);
            }
        }
    }

    /**
     * First non-empty attribute value among the item's products.
     *
     * @param Product[] $products
     * @param string $code
     * @return string
     */
    private function getAttribute(array $products, string $code): string
    {
        foreach ($products as $product) {
            $value = trim((string)$product->getData($code));
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    /**
     * An item is exempt when its product, or the configurable or bundle it belongs to, is marked exempt.
     *
     * @param Product[] $products
     * @return bool
     */
    private function isExempt(array $products): bool
    {
        foreach ($products as $product) {
            if ((bool)$product->getData('dutify_exempt')) {
                return true;
            }
        }

        return false;
    }

    /**
     * ID of the underlying quote item, also for multishipping address items.
     *
     * @param AbstractItem $item
     * @return int
     */
    private function getQuoteItemId(AbstractItem $item): int
    {
        return (int)($item instanceof AddressItem ? $item->getQuoteItemId() : $item->getId());
    }

    /**
     * Format an amount so that equal amounts always produce equal requests.
     *
     * @param float $amount
     * @return string
     */
    private function format(float $amount): string
    {
        return number_format($amount, 4, '.', '');
    }
}
