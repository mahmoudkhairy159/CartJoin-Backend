<?php

declare(strict_types=1);

return [

    'refunds' => [
        'list-retrieved' => 'تم استرجاع المبالغ المستردة.',
        'retrieved' => 'تم استرجاع المبلغ المسترد.',
        'preview-generated' => 'تم إنشاء معاينة الاسترداد.',
        'created' => 'تم بدء عملية الاسترداد.',
        'settled' => 'تمت تسوية المبلغ المسترد.',
        'withdrawn' => 'تم سحب المبلغ المسترد.',
        'feature-unavailable' => 'طريقة الاسترداد المطلوبة غير متوفرة حالياً.',
    ],

    'refund-status' => [
        'pending' => 'معلق',
        'manual-pending' => 'بانتظار التسوية اليدوية',
        'succeeded' => 'تم بنجاح',
        'failed' => 'فشل',
    ],

    'errors' => [
        'not-found' => 'المبلغ المسترد غير موجود.',
    ],

    'acl' => [
        'refunds' => [
            'refunds' => 'المبالغ المستردة',
            'show' => 'عرض المبالغ المستردة',
        ],
    ],

    'tenant-acl' => [
        'refunds' => [
            'refunds' => 'المبالغ المستردة',
            'show' => 'عرض المبالغ المستردة',
            'create' => 'إنشاء مبالغ مستردة',
            'settle' => 'تسوية المبالغ المستردة',
            'withdraw' => 'سحب المبالغ المستردة اليدوية',
        ],
    ],

    'vendor-acl' => [
        'refunds' => [
            'refunds' => 'المبالغ المستردة',
            'show' => 'عرض المبالغ المستردة',
        ],
    ],

];
