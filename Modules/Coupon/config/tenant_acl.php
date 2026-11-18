<?php

declare(strict_types=1);

return [

    'coupons' => [
        'name' => 'coupon::app.tenant.coupons.coupons',
        'sort' => 35,
        'permissions' => [
            [
                'key' => 'coupons.show',
                'name' => 'coupon::app.tenant.coupons.show',
            ],
            [
                'key' => 'coupons.create',
                'name' => 'coupon::app.tenant.coupons.create',
            ],
            [
                'key' => 'coupons.update',
                'name' => 'coupon::app.tenant.coupons.update',
            ],
            [
                'key' => 'coupons.destroy',
                'name' => 'coupon::app.tenant.coupons.destroy',
            ],
            [
                'key' => 'coupons.redemptions.show',
                'name' => 'coupon::app.tenant.coupons.redemptions-show',
            ],
            [
                'key' => 'coupons.export',
                'name' => 'coupon::app.tenant.coupons.export',
            ],
        ],
    ],

];
