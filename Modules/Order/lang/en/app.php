<?php

return [
    'orders' => [
        'list-retrieved' => 'Orders retrieved.',
        'retrieved' => 'Order retrieved.',
        'status-updated' => 'Order status updated.',
        'note-added' => 'Note added to order.',
        'confirmed' => 'Order confirmed.',
        'failed' => 'Order failed.',
        'cancelled' => 'Order cancelled.',
        'export-started' => 'Order export started.',
        'checkout-success' => 'Order placed successfully.',
        'payment-unavailable' => 'Your order was created, but payment could not be started because no payment method is available right now. Please contact support.',
    ],

    'checkout' => [
        'validation-failed' => 'Checkout validation failed.',
        'cart-empty' => 'Cart is empty.',
        'no-cart-found' => 'No active cart found.',
        'shipping-address-required' => 'Shipping address is required.',
        'billing-address-required' => 'Billing address is required.',
        'order-placed' => 'Order placed successfully.',
    ],

    'order-status' => [
        'pending' => 'Pending',
        'confirmed' => 'Confirmed',
        'processing' => 'Processing',
        'shipped' => 'Shipped',
        'delivered' => 'Delivered',
        'cancelled' => 'Cancelled',
        'refund-requested' => 'Refund Requested',
        'refunded' => 'Refunded',
    ],

    'payment-status' => [
        'pending' => 'Pending',
        'awaiting-confirmation' => 'Awaiting Confirmation',
        'pending-approval' => 'Pending Approval',
        'paid' => 'Paid',
        'failed' => 'Failed',
        'refunded' => 'Refunded',
        'partial-refund' => 'Partial Refund',
    ],

    'shipping-status' => [
        'pending' => 'Pending',
        'processing' => 'Processing',
        'shipped' => 'Shipped',
        'delivered' => 'Delivered',
        'returned' => 'Returned',
    ],

    'errors' => [
        'not-found' => 'Order not found.',
        'invalid-status-transition' => 'Invalid order status transition.',
        'cancellation-restricted' => 'Only a Tenant Admin may cancel an order in this status.',
    ],

    'notes' => [
        'internal' => 'Internal note.',
        'external' => 'Public note.',
    ],
];
