# Extension installation

How to install the Dutify extension for Magento and connect it to your Dutify account.

## How to install the extension

The extension is installed with Composer. If you don't manage your store's server yourself, send this page to your developer or hosting provider.

1. In your Magento root folder, run:

   ```bash
   composer require dutify/module-landed-cost
   bin/magento module:enable Dutify_LandedCost
   bin/magento setup:upgrade
   ```

2. If your store runs in production mode, also run:

   ```bash
   bin/magento setup:di:compile
   bin/magento setup:static-content:deploy
   ```

3. Clear the cache:

   ```bash
   bin/magento cache:flush
   ```

<Callout icon="⚠️" theme="warn">
  Install and test the extension in a staging environment before adding it to your production store.
</Callout>

### Headless stores

If your storefront uses GraphQL, install the add-on as well, then repeat steps 2 and 3:

```bash
composer require dutify/module-landed-cost-graph-ql
bin/magento module:enable Dutify_LandedCostGraphQl
bin/magento setup:upgrade
```

It adds a `dutify_landed_cost` field to cart prices and order totals.

## Connecting your Dutify account

You need a Dutify [plan](https://dutify.com/pricing) with API access.

1. On [Dutify.com](https://dutify.com/), go to **Account → API Access** and copy your API key.
2. In the Magento admin, go to **Stores → Configuration → Sales → Dutify**.
3. Paste the key into **API Key**.
4. Set **Enabled** to **Yes** and click **Save Config**.

![General settings with the API key and usage](images/settings-general.jpg)

Dutify checks the key when you save. If the key isn't recognized, or your plan doesn't include API access, you'll see a message and the key isn't saved. Once connected, **Usage This Month** shows how many calculations you have left.

## Checking that it works

1. Add a product to the cart in your storefront.
2. Go to checkout and enter an address in another country.
3. Choose a shipping method and continue to **Review & Payments**.

The duties and taxes appear above the order total. If they don't, see [Duties don't appear at checkout](magento-settings#duties-dont-appear-at-checkout).
