# Orders, invoices and refunds

Find the duties, taxes and HS codes for each order, and refund duties when a customer returns something.

## Duties on the order

Open an order under **Sales → Orders**. The duties and taxes your customer paid are in **Order Totals**, and a note under **Notes for this Order** shows what they're made of. The note lists everything Dutify calculated, including anything you've chosen not to charge. Customers can't see this note.

![Duties in the order totals and the order note](images/order.jpg)

Each item also shows the **HS Code** for the destination country.

<Callout icon="ℹ️" theme="info">
  When you book the shipment with your carrier, use these HS codes on your labels and customs forms. They're specific to the destination, so they can differ from the code you entered on the product.
</Callout>

If you show duties as an estimate (DDU), the amount appears below the order total, marked as not included.

If Dutify couldn't calculate the duties and the order went through without them, the note says so. The customer may then have to pay on delivery.

## Invoices

Duties and taxes are charged in full on the first invoice, the same way Magento handles shipping. If you cancel that invoice, they move to the next one.

## Refunding duties

1. Open the order and click **Credit Memo**.
2. Under **Refund Totals**, change **Refund Duties & Taxes** (**Refund Duties, Taxes & Handling Fee** if the order has a separate handling fee) to the amount you want to give back. It starts at everything that hasn't been refunded yet, so set it to `0` to keep the duties.
3. Click **Update Totals**, then complete the refund.

![The duties amount in a credit memo](images/refund.jpg)

You can refund duties in several parts, up to the amount that was charged.

<Callout icon="⚠️" theme="warn">
  Refunding a customer doesn't recover duties already paid to customs. Ask your carrier whether you can claim them back.
</Callout>

### Refunds from other systems

If an ERP, helpdesk or other system creates refunds through Magento's API, duties are only refunded when all remaining items are refunded. To refund a specific amount, the system needs to send `base_dutify_refund`:

```json
{
  "arguments": {
    "shipping_amount": 0,
    "adjustment_positive": 0,
    "adjustment_negative": 0,
    "extension_attributes": { "base_dutify_refund": 12.50 }
  }
}
```

## Editing an order

When you edit or reorder an order in the Magento admin, duties are calculated again for the new order.

## Auditing calculations

Dutify saves every calculation, with each tax and explanatory notes. To open it, log in to [Dutify](https://dutify.com/accounts/login) and click **View the calculation in Dutify** in the order note. You can also find it under **Account → Landed cost calculations**.
