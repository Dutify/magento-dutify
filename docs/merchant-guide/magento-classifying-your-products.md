# Classifying your products

This optional step will improve the accuracy of duty and tax calculations.

To calculate duties and taxes, each product needs a classification. If you don't provide one, Dutify classifies the product from its name.

<Callout icon="✅" theme="okay">
  We recommend adding a **Dutify Classification ID** or an **HS code** to your products, starting with your best sellers.
</Callout>

## Product fields

The extension adds a **Dutify** section to every product.

![The Dutify section on a product](images/product-fields.jpg)

| Field | Purpose | Example |
| :--- | :--- | :--- |
| HS Code | The product's HS code, full or partial. | `6110.20` |
| HS Code Country | The country whose tariff the code comes from. Leave it empty if the code is for the destination country. | United States |
| Exempt From Duties and Taxes | Leaves the product out of all calculations. | No |
| Dutify Classification ID | Assigns the product to a Dutify category. This takes priority over the HS code. | `2549` |

Dutify also uses Magento's own **Country of Manufacture** field as the country of origin. If it's empty, the product is treated as made in the country you ship from.

### Configurable, bundle and grouped products

* **Configurable products** - Dutify uses the values on the variant the customer chose. If a field is empty there, it uses the value on the main product, so you only need to fill it in once.
* **Bundles with a dynamic price** - each item in the bundle is calculated with its own values.
* **Bundles with a fixed price** - the bundle is calculated as one product, with the values on the bundle.
* **Grouped products** - each product is calculated separately.

Marking a configurable product or a bundle as exempt also exempts everything in it.

## How to classify a product

1. In the Magento admin, go to **Catalog → Products** and open a product.
2. Expand the **Dutify** section.
3. Enter a **Dutify Classification ID**, or an **HS Code** and its **HS Code Country**.
4. Click **Save**.

<Callout icon="💡" theme="default">
  Tip: to update many products at once, use Magento's product import with the columns `dutify_hs_code`, `dutify_hs_country`, `dutify_exempt`, `dutify_classification_id` and `country_of_manufacture`.
</Callout>

### Where do I find classification IDs and HS codes?

* Search for a product with our [HS Lookup tool](https://dutify.com/hs-lookup). The classification ID is on the results page.
* Browse our [Classifications](https://dutify.com/classifications) tree.
* [Contact us](https://dutify.com/contact-us) if you'd like our experts to classify your whole catalog. This service is billed separately from your subscription.
