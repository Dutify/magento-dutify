# Dutify for Magento: GraphQL

Adds import duties and taxes from [Dutify for Magento](https://github.com/Dutify/magento-dutify) to the cart and order GraphQL queries. Install it when your storefront uses GraphQL, for example a headless or PWA store. Luma stores don't need it.

```bash
composer require dutify/module-landed-cost-graph-ql
bin/magento module:enable Dutify_LandedCostGraphQl
bin/magento setup:upgrade
```

## Fields

`dutify_landed_cost` is available on `CartPrices` and `OrderTotal`:

```graphql
{
  cart(cart_id: "CART_ID") {
    prices {
      grand_total { value currency }
      dutify_landed_cost {
        label
        mode
        amount { value currency }
        handling_fee {
          label
          amount { value currency }
        }
      }
    }
  }
}
```

- The field is `null` when duties don't apply, or haven't been calculated yet. By default that's until the cart has a shipping address and a shipping method.
- `mode: DDP` means the amount is charged and is already in `grand_total`.
- `mode: DDU` means the amount is an estimate that the buyer pays on delivery. It is **not** in `grand_total`, so show it separately.
- `handling_fee` is set only when the merchant shows the fee on its own line. It is part of `grand_total` and is not included in `amount`.

## Refused orders

If the merchant doesn't allow orders without duties and Dutify can't be reached, `placeOrder` returns the reason in `errors.message` instead of Magento's generic server error.
