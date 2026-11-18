<?php

declare(strict_types=1);

return [
    'name' => 'Storefront',
    'preview_origins' => json_decode((string) env('STOREFRONT_PREVIEW_ORIGINS', '{}'), true) ?: [],
];
