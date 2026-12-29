# Dutify for Magento

Duties and import taxes at checkout for **Magento Open Source**, powered by the [Dutify](https://dutify.com) landed cost API.

See the [merchant guide](https://docs.dutify.com/docs/magento) for setup and everyday use, and the [changelog](CHANGELOG.md) for what's new.

The module adds an **Import duties & taxes** line to the cart and checkout totals for international orders. Magento works out shipping as usual. The module sends the cart, the destination and the shipping cost to Dutify, and charges the result (DDP) or shows it as an estimate (DDU). Billing is between the merchant and Dutify: you need a Dutify plan that includes API access.

## Requirements

- Magento Open Source 2.4.7, 2.4.8 or 2.4.9 (Mage-OS also works)
- PHP 8.2 – 8.5, as supported by your Magento version
- A Dutify API key from [dutify.com](https://dutify.com)

It should also install on Adobe Commerce 2.4, on-premises or on cloud infrastructure, but we haven't tested it there yet. Please [contact us](https://dutify.com/contact-us) first. Adobe Commerce as a Cloud Service isn't supported.

## Installation

```bash
composer require dutify/module-landed-cost
bin/magento module:enable Dutify_LandedCost
bin/magento setup:upgrade
bin/magento setup:di:compile        # production mode only
bin/magento setup:static-content:deploy   # production mode only
bin/magento cache:flush
```

Then go to **Stores › Configuration › Sales › Dutify**, paste your API key and set **Enabled** to Yes. The key is checked with Dutify when you save.

If your store uses GraphQL, for example with a headless storefront, also install `dutify/module-landed-cost-graph-ql`.

## Setting it up

1. **Ship-from country.** By default the module uses the country under Sales › Shipping Settings › Origin. Set a different one if your goods leave from elsewhere.
2. **Who pays duties.** *DDP* charges duties at checkout as part of the order total. *DDU* shows an estimate that the buyer pays on delivery.
3. **Products.** In the **Dutify** section of each product you can set an HS code, the country that code belongs to, or mark the product as exempt. Products without an HS code are classified by their name. The country of origin comes from Magento's own **Country of Manufacture** field.
4. **If Dutify is unavailable.** Choose whether orders go through without duties or are stopped.

## How it calculates

- Duties are calculated once the shopper has picked a shipping method, using the price after discounts and without tax, plus the shipping cost.
- Domestic orders, orders within the EU, virtual products, exempt products and countries you have not enabled are skipped.
- Each new calculation uses one Dutify credit. Identical requests are reused for 10 minutes across carts, and for up to 24 hours within one cart.
- The full duties are charged on the first invoice. Credit memos in the admin include an editable refund amount.
- If duties go up between the last checkout step and placing the order, for example because Dutify was briefly unavailable, the shopper is shown the new amount and has to confirm once more.
- If your API key stops working or you run out of credits, a warning appears in the admin.
- Errors are written to `var/log/dutify.log`.

### Things to check in your store

- **Tax rules for other countries.** If Magento already charges VAT or GST for a destination outside the EU, such as the UK, set *Include Import Tax* to No or leave that country out. Otherwise shoppers pay the tax twice.
- **Apple Pay and Google Pay on the cart page.** Set *Calculate on Cart Page* to Yes, so the amount in the wallet includes duties.

### Refunds through the API

`POST /V1/order/:orderId/refund` and `POST /V1/invoice/:invoiceId/refund` refund duties only when every remaining item is refunded. To refund a specific amount, in base currency:

```json
{"arguments": {"shipping_amount": 0, "adjustment_positive": 0, "adjustment_negative": 0,
               "extension_attributes": {"base_dutify_refund": 12.50}}}
```

## Development

```bash
composer install     # magento/* packages come from the Mage-OS mirror; no Adobe keys needed
composer ci          # lint + phpcs (Magento2 standard) + phpstan + phpunit
```

`dev/mock-api/index.php` is a local stand-in for the Dutify API, so you can develop and test without using credits.

CI (CircleCI) runs the unit tests against every supported Magento 2.4.x line and PHP version pair.

## License

[OSL-3.0](LICENSE.txt)
