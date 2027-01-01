# Extension settings

Choose what Dutify charges at checkout, where, and how the charges appear.

To update the settings:

1. In the Magento admin, go to **Stores → Configuration → Sales → Dutify**.
2. Change the settings as required and click **Save Config**.

If you have several websites, use **Scope** at the top left to give each one its own settings, including its own API key. Labels can also be different for each store view, for example to translate them.

## General

* **Enabled** - turns the extension on or off.
* **API Key** - your Dutify API key. It's stored encrypted and checked with Dutify when you save.
* **Usage This Month** - how many calculations you've used and have left. It can take a few minutes to update.

## Calculation

![Calculation settings](images/settings-calculation.jpg)

* **Ship-from Country** - the country your orders ship from. Leave it empty to use the country in **Sales → Shipping Settings → Origin**.
* **Restrict Destination Countries** - set to **Yes** to calculate duties only for certain countries, then pick them under **Calculate For These Countries**.
  * Recommendation: use this if your courier only supports <Glossary>DDP</Glossary> shipping to certain countries.
* **Include Duty**, **Include Import Tax (VAT/GST)**, **Include Additional Taxes and Charges** and **Include Excise** - choose what is included in the amount.
  * Recommendation: keep all of them on, unless Magento already charges one of them.
* **Use Preferential Rates** - applies reduced rates under free-trade agreements.
  * Recommendation: leave this off unless you can provide a certificate of origin.
* **Default Transport Mode** and **Transport Mode by Carrier** - tell Dutify whether orders travel by post, courier or freight, which affects some import fees.
* **Calculate on Cart Page** - also shows duties with the shipping estimate on the cart page. This uses more calculations.
  * Recommendation: set this to **Yes** if you offer Apple Pay or Google Pay on the cart page, so that the wallet shows the full amount.

<Callout icon="⚠️" theme="warn">
  **Already charging VAT or GST in Magento?** If your Magento tax rules cover a country outside the EU, such as the UK, set **Include Import Tax (VAT/GST)** to **No** or leave that country out. Otherwise customers pay the tax twice.
</Callout>

## Checkout

![Checkout settings](images/settings-checkout.jpg)

* **Who Pays Duties**
  * **Charge at checkout (DDP)** - duties and taxes are part of the order total.
  * **Show an estimate, buyer pays on delivery (DDU)** - the amount is shown below the order total and isn't charged.
* **Duties and Taxes Label** - the name of the line in the cart and checkout.
* **Handling Fee Label** - if you've set up a [handling fee](handling-fees) in Dutify, enter a label to show it on its own line. Leave it empty to include it in the duties and taxes line. Handling fees aren't included when you show duties as an estimate (DDU).
* **Estimate Label** - the name of the line when you show an estimate.
* **If Duties Cannot Be Calculated** - choose whether orders still go through without duties, or are stopped, when Dutify can't provide a result.

## How your calculations are used

Dutify calculates duties once the customer has entered an address and chosen a shipping method. A new calculation is only made when something that affects the result changes, such as the products, the address or the shipping cost.

Duties are based on what the customer pays: product prices after discounts and without tax, plus the shipping cost.

## Paying with PayPal from the cart page

If you use PayPal Express Checkout, customers can pay in two places:

* **At checkout** - the total in PayPal already includes duties.
* **With the PayPal button on the cart page** - your store doesn't have the customer's full address yet, so PayPal first shows the total without duties. The customer then returns to the **Review Order** page in your store, where duties are added. They place the order there, and PayPal charges the total shown on that page.

## Duties don't appear at checkout

Check the following:

1. **Enabled** is set to **Yes** and an **API Key** is saved.
2. The order ships to a different country than your ship-from country. Domestic orders and orders within the EU have no import duties.
3. The destination is one you've chosen, if **Restrict Destination Countries** is on.
4. You still have calculations left under **Usage This Month**.
5. The products aren't virtual or marked as exempt.
6. The order is actually subject to duties or taxes. Many countries charge nothing below a certain value, and a line with nothing to charge isn't shown.

If your key stops working or you run out of calculations, a warning also appears at the top of the Magento admin. Your developer can find details of every failed calculation in `var/log/dutify.log`. If you're still stuck, [contact us](https://dutify.com/contact-us).

## Other Dutify settings

These settings also affect your Magento store, even though you change them in Dutify:

* [EU IOSS configuration](eu-ioss-configuration)
* [Low-value GST settings](low-value-gst-settings)
* [Handling fees](handling-fees)
