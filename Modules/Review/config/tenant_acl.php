<?php

declare(strict_types=1);

return [
    'review-reminders' => ['name' => 'Review reminder operations / تشغيل تذكيرات التقييم', 'sort' => 161, 'permissions' => [
        ['key' => 'review-reminders.show', 'name' => 'View reminder checks / عرض فحوص التذكير'],
        ['key' => 'review-reminders.retry', 'name' => 'Retry failed checks / إعادة الفحوص الفاشلة'],
    ]],

    'reviews' => [
        'name' => 'review::app.tenant-acl.reviews.reviews',
        'sort' => 160,
        'permissions' => [
            ['key' => 'reviews.show', 'name' => 'review::app.tenant-acl.reviews.show'],
            ['key' => 'reviews.approve', 'name' => 'review::app.tenant-acl.reviews.approve'],
            ['key' => 'reviews.reject', 'name' => 'review::app.tenant-acl.reviews.reject'],
            ['key' => 'reviews.respond', 'name' => 'review::app.tenant-acl.reviews.respond'],
            ['key' => 'reviews.export', 'name' => 'review::app.tenant-acl.reviews.export'],
            ['key' => 'review_settings.manage', 'name' => 'review::app.tenant-acl.reviews.settings-manage'],
        ],
    ],

];
