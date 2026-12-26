# Buyer invoices

Start with the [checkout contract](CHECKOUT.md). One invoice groups the orders created for a checkout. An invoice belongs to one buyer. The [payment flow](../Payment/README.md) checks each order against that buyer before settlement. A failed payment attempt can be retried against the original invoice.

[Checkout atomicity](Tests/Feature/CheckoutAtomicityTest.php) and [invoice numbering](Tests/Feature/AtomicInvoiceNumberingTest.php) cover creation. [Cancellation tests](Tests/Feature/CancelInvoiceWhenAllOrdersCancelledTest.php) cover the final order. [Credit notes](App/Services/CreditNoteService.php) and [refunds](../Refund/README.md) preserve the financial trail.
