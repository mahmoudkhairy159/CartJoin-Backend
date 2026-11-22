<?php

declare(strict_types=1);

return [
    'name' => 'PriceList',
    'priority_tenants' => env('PRICE_LIST_PRIORITY_TENANTS', ''),
    'comparison_tenants' => env('PRICE_LIST_COMPARISON_TENANTS', ''),
    'legacy_group_selection_tenants' => env('PRICE_LIST_LEGACY_GROUP_SELECTION_TENANTS', ''),
    'contract_tenants' => env('PRICE_LIST_CONTRACT_TENANTS', ''),
];
