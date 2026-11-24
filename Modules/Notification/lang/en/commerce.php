<?php

declare(strict_types=1);

return [
    'checkout_placed' => [
        'title' => 'Order received',
        'message' => 'We received your checkout. You can view your orders in your account.',
    ],
    'order_placed' => [
        'title' => 'Order received',
        'message' => 'We received your order :number.',
    ],
    'order_placed_staff' => [
        'title' => 'New order',
        'message' => 'Order :number was placed.',
    ],
    'order_confirmed' => [
        'title' => 'Order confirmed',
        'message' => 'Your order :number was confirmed.',
    ],
    'order_cancelled' => [
        'title' => 'Order cancelled',
        'message' => 'Your order :number was cancelled.',
    ],
    'refund_succeeded' => [
        'title' => 'Refund processed',
        'message' => 'A refund for order :number was processed.',
    ],
    'low_stock' => [
        'title' => 'Low stock',
        'message' => 'Variant :variant reached its low-stock threshold. Units available: :available.',
    ],
    'invoice_available' => [
        'title' => 'Invoice ready',
        'message' => 'Invoice :number is available in your account.',
    ],
    'webhook_disabled' => [
        'title' => 'Webhook disabled',
        'message' => 'Webhook :id was disabled after repeated delivery failures. Review it in your dashboard.',
    ],
];
