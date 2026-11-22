<?php

declare(strict_types=1);

return [
    'name' => 'FlashSale',
    'enabled_tenant_ids' => env('FLASH_SALE_ENABLED_TENANT_IDS', '*'),
    'buyer_release_override' => env('FLASH_SALE_BUYER_RELEASE_OVERRIDE'),
    'allocation_ttl_minutes' => 15,
];
