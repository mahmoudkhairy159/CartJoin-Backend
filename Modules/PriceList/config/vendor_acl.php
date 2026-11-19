<?php

declare(strict_types=1);

return [
    'price-list-agreements' => [
        'name' => 'pricelist::contracts.agreements',
        'sort' => 31,
        'permissions' => [
            ['key' => 'price-list-agreements.show', 'name' => 'pricelist::contracts.show_agreements'],
            ['key' => 'price-list-agreements.decide', 'name' => 'pricelist::contracts.decide_agreements'],
        ],
    ],
];
