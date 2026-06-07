<?php

return [
    'name' => 'Vehicle',
    'vehicle_brand_logo_size' => env('vehicle_BRAND_LOGO_SIZE', 5048),
    'vehicle_brand_logo_mimes' => env('vehicle_BRAND_LOGO_MIMES', 'jpeg,png,jpg,webp,svg'),
    'vehicle_image_size' => env('vehicle_IMAGE_SIZE', 5048),
    'vehicle_image_mimes' => env('vehicle_IMAGE_MIMES', 'jpeg,png,jpg,webp,svg'),
    'attribute_group_icon_size' => env('ATTRIBUTE_GROUP_ICON_SIZE', 2048),
    'attribute_group_icon_mimes' => env('ATTRIBUTE_GROUP_ICON_MIMES', 'jpeg,png,jpg,webp,svg'),
];
