# Dutify for Magento

Duties and import taxes at checkout for **Magento Open Source** and **Adobe Commerce** (on-premises and cloud infrastructure), powered by the [Dutify](https://dutify.com) landed cost API.

> **Status:** in development. See [PLAN.md](PLAN.md) for the v1 scope.

The module adds an **Import duties & taxes** line to the cart and checkout totals for international orders. Magento works out shipping as usual. The module sends the cart, the destination and the shipping cost to Dutify, and charges the result (DDP) or shows it as an estimate (DDU). Billing is between the merchant and Dutify: you need a Dutify plan that includes API access.

## Requirements

- Magento Open Source or Adobe Commerce 2.4.7, 2.4.8 or 2.4.9 (Mage-OS also works)
- PHP 8.2 – 8.5, as supported by your Magento version
- A Dutify API key from [dutify.com](https://dutify.com)

## Installation

```bash
composer require dutify/module-landed-cost
bin/magento module:enable Dutify_LandedCost
bin/magento setup:upgrade
bin/magento setup:di:compile        # production mode only
bin/magento setup:static-content:deploy   # production mode only
bin/magento cache:flush
```

Then go to **Stores › Configuration › Sales › Dutify**, paste your API key and enable the module.

## Development

```bash
composer install     # magento/* packages come from the Mage-OS mirror; no Adobe keys needed
composer ci          # lint + phpcs (Magento2 standard) + phpstan + phpunit
```

CI (CircleCI) runs the unit tests against every supported Magento 2.4.x line and PHP version pair.

## License

[OSL-3.0](LICENSE.txt)
