<?php

declare(strict_types=1);

return [
    'wallet-settlement-retry-note' => 'Requested wallet settlement retry. Reason: :reason',
    'wallet-settlement-retry-queued' => 'Wallet settlement retry queued.',
    'physical-proof-required' => 'Confirm parcel dispatch or delivery in the packing workspace. Whole-order status requires sealed quantities and retained physical evidence.',
    'review-notice-title' => 'Order settlement needs review',
    'review-notice-message' => 'Payment was captured for order :number. Open the order and reconcile stock and tenders before fulfillment.',
    'already-dispatched' => 'This shipment has already been dispatched. Use the returns workflow.',
    'refund-authority' => 'Only authorized administrators can decide refunds.',
    'refund-incomplete' => 'The full order amount must be refunded before closing this refund.',
    'settlement-review' => 'Payment settlement requires review before fulfillment.',
    'dispatch-blocked' => 'This order cannot be dispatched in its current state.',
    'stock-unavailable' => 'Insufficient stock to ship this order.',

    'vendor-acl' => [
        'orders' => [
            'label' => 'Vendor Orders',
            'orders' => 'Vendor Orders',
            'show' => 'View vendor orders',
            'update-status' => 'Update vendor order status',
        ],
    ],

    'orders' => [
        'list-retrieved' => 'Orders retrieved.',
        'retrieved' => 'Order retrieved.',
        'status-updated' => 'Order status updated.',
        'note-added' => 'Note added to order.',
        'confirmed' => 'Order confirmed.',
        'failed' => 'Order failed.',
        'cancelled' => 'Order cancelled.',
        'export-started' => 'Order export started.',
    ],

    // Checkout messages moved to `invoice::app.checkout` — Modules/Invoice
    // owns the checkout flow (one checkout = one umbrella invoice).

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
        'expired' => 'Expired',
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
        'invalid-status-transition' => "Transition from ':from' to ':to' is not allowed.",
        'cancellation-restricted' => 'Only a Tenant Admin may cancel an order in this status.',
    ],

    'notes' => [
        'internal' => 'Internal note.',
        'external' => 'Public note.',
    ],
];
