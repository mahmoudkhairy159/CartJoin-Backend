<?php

declare(strict_types=1);

return [
    'coupons' => [
        'created-successfully' => 'Coupon created successfully.',
        'updated-successfully' => 'Coupon updated successfully.',
        'deleted-successfully' => 'Coupon deleted successfully.',
        'applied-successfully' => 'Coupon applied successfully.',
        'not-found' => 'Coupon not found.',
        'code-already-taken' => 'The coupon code :code is already in use for this store.',
        'percentage-out-of-range' => 'A percentage coupon value cannot exceed 100.',
        'immutable-tenant' => 'The coupon belongs to the store where it was created.',
        'invalid-money' => 'Enter an amount with up to eight whole digits and two decimal places.',
        'positive-value' => 'Enter a discount value greater than zero.',
        'has-redemptions' => 'This coupon has been redeemed and can no longer be deleted.',
        'batch-count-invalid' => 'Generate between 1 and 100 codes per batch.',
        'batch-request-conflict' => 'This batch request has already been used with different campaign rules.',
        'batch-terms-immutable' => 'Only the active status can be changed for a batch code.',
        'batch-code-retained' => 'Batch codes are kept for export and reporting. Deactivate the code to stop new uses.',
        'type' => [
            'percentage' => 'Percentage',
            'fixed' => 'Fixed amount',
            'free_shipping' => 'Free shipping',
        ],
        'reason' => [
            'not_found' => 'This coupon code is not valid.',
            'inactive' => 'This coupon is no longer active.',
            'not_started' => 'This coupon is not valid yet.',
            'expired' => 'This coupon has expired.',
            'usage_limit_reached' => 'This coupon has reached its usage limit.',
            'per_user_limit_reached' => 'You have already used this coupon the maximum number of times.',
            'below_minimum_order' => 'Your order total is below the minimum required to use this coupon.',
            'currency_mismatch' => 'This coupon is for a different currency.',
            'product_not_eligible' => 'This coupon does not apply to the items in your cart.',
            'first_order_only' => 'This coupon is only valid on a first order.',
            'not_stackable' => 'This coupon cannot be combined with another discount.',
            'zero_discount' => 'This coupon does not reduce your total.',
        ],
    ],
    'export' => [
        'no-coupons-found' => 'No coupons match the selected filters.',
        'failed' => 'The coupon export could not be generated.',
    ],
    'redemptions' => [
        'status' => [
            'pending' => 'Pending',
            'confirmed' => 'Confirmed',
            'released' => 'Released',
        ],
    ],
    'admin' => [
        'coupons' => [
            'coupons' => 'Coupons',
            'show' => 'View coupons',
            'create' => 'Create coupons',
            'update' => 'Update coupons',
            'destroy' => 'Delete coupons',
            'redemptions-show' => 'View coupon redemptions',
            'export' => 'Export coupons',
        ],
    ],
    'tenant' => [
        'coupons' => [
            'coupons' => 'Coupons',
            'show' => 'View coupons',
            'create' => 'Create coupons',
            'update' => 'Update coupons',
            'destroy' => 'Delete coupons',
            'redemptions-show' => 'View coupon redemptions',
            'export' => 'Export coupons',
        ],
    ],
];
