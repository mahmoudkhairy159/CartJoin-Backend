<?php

declare(strict_types=1);

return [
    'name' => 'PriceList',
    'priority_tenants' => env('PRICE_LIST_PRIORITY_TENANTS', ''),
    'comparison_tenants' => env('PRICE_LIST_COMPARISON_TENANTS', ''),
    'contract_tenants' => env('PRICE_LIST_CONTRACT_TENANTS', ''),
];
