<?php

declare(strict_types=1);

return [

    'coupons' => [
        'name' => 'coupon::app.admin.coupons.coupons',
        'sort' => 75,
        'permissions' => [
            [
                'key' => 'coupons.show',
                'name' => 'coupon::app.admin.coupons.show',
            ],
            [
                'key' => 'coupons.create',
                'name' => 'coupon::app.admin.coupons.create',
            ],
            [
                'key' => 'coupons.update',
                'name' => 'coupon::app.admin.coupons.update',
            ],
            [
                'key' => 'coupons.destroy',
                'name' => 'coupon::app.admin.coupons.destroy',
            ],
            [
                'key' => 'coupons.redemptions.show',
                'name' => 'coupon::app.admin.coupons.redemptions-show',
            ],
            [
                'key' => 'coupons.export',
                'name' => 'coupon::app.admin.coupons.export',
            ],
        ],
    ],

];
