# Dutify for Magento: v1 plan

A PHP module (`Dutify_LandedCost`, composer `dutify/module-landed-cost`) that runs on the merchant's Magento. It does what [woo-dutify](https://github.com/Dutify/woo-dutify) does, in Magento's own terms:

- The merchant pastes a Dutify API key and pays Dutify directly. API access is gated on the plan, as for BigCommerce and WooCommerce.
- The module adds a duties total line after Magento has calculated shipping, and sends that shipping cost to `POST /api/v1/landed_cost_calculator`.
- Nothing runs on Dutify's side apart from the existing API.

**Targets:** Magento Open Source 2.4.7, 2.4.8 and 2.4.9, on PHP 8.2–8.5. Mage-OS works too. Adobe Commerce on-prem/PaaS should work, but it's untested, so we don't advertise it (decided 2026-12-29). Gift cards, store credit and reward points need checking first.

**Out of scope:** Adobe Commerce as a Cloud Service (SaaS) can't install PHP modules. It needs an App Builder app on the custom-fees webhook, and we'll build that if a customer asks.

## Decisions

| Topic | Decision |
|---|---|
| Distribution | Public GitHub repo `Dutify/magento-dutify` and Packagist. Adobe Marketplace later, once the terms on "converted indirect SaaS leads" (15%) are checked. |
| Checkout mechanism | A custom quote total, not a carrier. Magento allows extra totals at checkout natively. |
| Customs value per item | The price after cart discounts: `(base_row_total − base_discount_amount + base_discount_tax_compensation_amount) / qty`, excluding tax. woo-dutify sends the list price; this is deliberately different. |
| When to calculate | By default, only once a shipping method is selected, which avoids a zero-shipping call followed by a second one. Merchants can enable calculation on the cart page estimate. |
| Currency | Base currency in and out. Magento converts to the quote currency for display. |
| Front ends in v1 | Luma and GraphQL. Hyvä is on hold (decided 2026-12-27): it would be a separate compat package, and testing its checkout needs a paid Hyvä Checkout license. |
| License | OSL-3.0, the same as Magento core. |

## Configuration

Under Stores › Configuration › Sales › Dutify, with website scope.

| Field | Notes (woo-dutify option it mirrors) |
|---|---|
| Enabled | `dutify_is_enabled` |
| API key | Encrypted backend model. Validated on save with `GET /api/v1/countries/US`. A 403 shows a plan upgrade message. (`dutify_api_token`) |
| Ship-from country | Defaults to `shipping/origin/country_id`. (`dutify_ship_from`) |
| Restrict destinations | A multiselect of countries. (`dutify_restrict_countries`, `dutify_enabled_countries`) |
| Include duty / import tax / additional taxes / excise | Four yes/no fields. (`dutify_*_calculation`) |
| Preferential rates | Sends `certificate_of_origin`. (`dutify_use_preferential_rates`) |
| Mode | DDP (charged line) or DDU (estimate row plus an order comment). (`dutify_use_ddu`) |
| Labels | Duty & tax, handling fee (blank = folded into the main line), DDU. (`dutify_*_label`) |
| Transport mode map | Carrier code mapped to postal, courier or freight. Default postal. (new) |
| Calculate on cart page | Off by default. (inverse of `dutify_only_checkout_calculations`) |
| On API failure | Allow the order without duties, or block checkout. (new) |
| Usage | Read-only. Shows credits remaining from `/api/v1/usage`. (new) |

**Product attributes** (data patch):
- `dutify_hs_code` (text)
- `dutify_hs_country` (select)
- `dutify_exempt` (yes/no)
- `dutify_classification_id` (text, optional)

Origin comes from the native `country_of_manufacture` attribute.

## Calculation flow

1. **The `dutify_landed_cost` total collector.** It is declared in `etc/sales.xml`, sorted after shipping and discount, before grand total, and is not taxed. It runs per shipping address and skips the call when:
   - The module is disabled, or there is no key.
   - There is no destination country yet, or the method is not selected (unless cart-page calculation is on).
   - The order is domestic, or both countries are in the EU (no import duty or import VAT is due).
   - The destination is not allowed.
   - Every item is exempt or virtual.
2. **Line items.** These come from the address items.
   - For configurables, the child product supplies the HS code and origin, falling back to the parent; the parent row supplies the price.
   - For bundles, the children supply both.
   - `external_id` = the quote item ID.
3. **Request fields:**
   - `shipping_cost` = the address `base_shipping_amount` minus `base_shipping_discount_amount`, so it is after discounts like the item prices.
   - `mode_of_transport` comes from the carrier map.
   - `external_reference` = `magento:<store code>:<quote id>`.
   - `?output_currency_code=<base>`.
4. **Caching.**
   - Dutify only charges a credit when a new result is saved, and the server-side cache lasts 2 minutes. Magento collects totals many times per request, so we cache client-side.
   - The SHA-256 of the request payload is stored on the quote address together with the result.
   - There is also a 10-minute entry in a module cache type.
   - The API is only called when the hash changes, or after 24 hours.
   - After a failure, the module waits 30 seconds before calling again, so an outage doesn't slow down every page.
5. **Applying the result.**
   - DDP: `dutify_amount` and `base_dutify_amount` are added to the address totals, with an optional separate handling fee line.
   - DDU: nothing is added to the grand total. The amount is stored for the estimate row.
   - Both: `dutify_calculation_id` and the per-item HS codes are stored.
6. **API client.**
   - 10-second timeout. A failure within 2 seconds is retried once; a slow one isn't, because Dutify may still finish and bill the first request.
   - User-Agent: `Magento/<edition> <version>; Plugin/<version>`.
   - Failures are logged to `var/log/dutify.log`.

## Persistence and sales documents

**Columns (`db_schema.xml`):**
- On `quote_address`, `sales_order`, `sales_invoice` and `sales_creditmemo`: `dutify_amount`, `base_dutify_amount`, `dutify_handling_amount`, `base_dutify_handling_amount`, `dutify_mode`, `dutify_label`, `dutify_handling_label`.
- On `quote_address` and `sales_order` only, in addition: `dutify_calculation_id`, `dutify_request_hash`, `dutify_status`, `dutify_breakdown` (JSON).
- On `quote_item` and `sales_order_item`: `dutify_hs_code`.

**Copying from quote to order:** an observer on `sales_model_service_quote_submit_before`, and one for multishipping orders. `fieldset.xml` isn't used, because Magento drops custom fields it copies to an order.

**Invoices:** an invoice total collector puts the full duties on the first invoice, the way shipping works.

**Credit memos:** a credit memo total collector adds an editable "Refund duties" input in the admin credit memo form. It defaults to the amount not yet refunded, mirroring "Refund Shipping". Refunds through the API only include duties when all remaining items are refunded, or when `base_dutify_refund` is given.

**After the order is placed:** an observer adds an order comment with the breakdown, and in DDU mode a note that the amount is payable on delivery. The comment links to `https://dutify.com/landed-cost-results/<id>`.

## Display surfaces

- **Cart and checkout.** In Luma, through `checkout_cart_index.xml`, `checkout_index_index.xml` and Knockout total components. The DDU estimate row is a separate component.
- **Admin.** Order and invoice/credit memo totals blocks (`sales_order_view`, `sales_order_invoice_*`, `sales_order_creditmemo_*` layouts), plus admin order create.
- **Emails and PDFs.** Order, invoice and credit memo email totals, and PDF totals (`etc/pdf.xml`).
- **GraphQL.** `CartPrices.dutify_landed_cost { label amount mode }` and the same on `OrderTotal`. This ships as a second package, `dutify/module-landed-cost-graph-ql`, so stores that have removed GraphQL modules still install cleanly.

## Testing and tooling

- **Unit tests (PHPUnit 10):** payload building (discounted price, configurable and bundle items, exemptions), response application, cache hits and misses, error paths.
- **Integration tests (Magento framework):** totals collection, copying from quote to order, invoice and credit memo math.
  - They run against the local Docker store.
  - Adding them to CI needs a MySQL/OpenSearch job. That's a step 6 item.
- **Static analysis:** PHPCS with the Magento2 standard (Marketplace EQP level), PHPStan level 6 with `bitexpert/phpstan-magento`, and PHP lint.
- **CircleCI matrix:**

  | Magento | PHP |
  |---|---|
  | 2.4.7 | 8.2, 8.3 |
  | 2.4.8 | 8.3, 8.4 |
  | 2.4.9 | 8.4, 8.5 |
- **Local store:** docker-magento running 2.4.9 with Luma sample data, pulled from the Mage-OS mirror. The module is mounted from this repo.

## Milestones

1. **Scaffold:** repo, composer, CI, local Docker store. *(Repo and CI config done 2026-12-13, local store 2026-12-27.)*
2. **Config:** settings, API client and key validation, product attributes. *(Built 2026-12-27.)*
3. **Checkout:** total collector, caching, Luma cart and checkout display, DDU mode. *(Built 2026-12-27.)*
4. **Sales documents:** copying to the order, invoices, credit memos, emails and PDFs, order comment and HS codes. *(Built 2026-12-27.)*
5. **GraphQL and admin:** the GraphQL package, admin order create, multi-currency and multi-store checks. *(Built 2026-12-27.)*
6. **Hardening and release:** failure modes, integration tests in CI, docs.dutify.com page, Packagist 1.0.0. *(Failure modes and integration tests built 2026-12-27. Still to do: turn on CircleCI, a test with a live API key, docs page, Packagist release.)*

**After v1:**
- Hyvä compat package, if merchants ask for it.
- An admin "Recalculate duties" action.
- An optional carrier-rate mode that puts duties into the shipping rate.
- Live DHL/FedEx rates via `dutify_carriers`.
- Adobe Marketplace listing.
- An App Builder app for Adobe Commerce as a Cloud Service.

## Dutify main app follow-ups (not blocking)

- **Cache bug:** the cache key in `Api::V1::LandedCostCalculatorController#generate_cache_key` ignores `output_currency_code`. The same body requested in two output currencies within 2 minutes returns the first currency. This affects all integrations.
- **Docs:** a Magento docs page.
- **Pricing:** confirm the cheapest plan with API access is appropriate for Magento merchants.
