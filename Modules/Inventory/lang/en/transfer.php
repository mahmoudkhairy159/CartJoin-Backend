<?php

declare(strict_types=1);

return [
    'permission' => 'Transfer inventory between locations',
    'request_conflict' => 'This transfer request key was already used for different details.',
    'insufficient_stock' => 'The source location does not have enough unreserved stock.',
    'location_retained' => 'This location has inventory or order history. Disable it to preserve those records.',
];
