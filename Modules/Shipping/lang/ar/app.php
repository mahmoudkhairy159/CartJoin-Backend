<?php

declare(strict_types=1);

return [
    'fulfillment' => [
        'states' => ['draft' => 'مسودة التجهيز', 'sealed' => 'تجهيز مؤكد'],
        'actions' => ['saved' => 'حُفظت مسودة التجهيز', 'sealed' => 'تأكد تجهيز جميع الكميات',
            'reopened' => 'أعيد فتح التجهيز للتصحيح', 'parcel_voided' => 'أُلغي طرد غير مستخدم'],
        'actors' => ['platform' => 'فريق المنصة', 'tenant' => 'فريق المتجر', 'vendor' => 'فريق البائع',
            'system' => 'النظام', 'unknown' => 'فاعل غير محدد'],
    ],
    'admin' => [
        'shipments' => [
            'shipments' => 'الشحنات',
            'show' => 'عرض الشحنات',
        ],
    ],
    'tenant' => [
        'zones' => [
            'zones' => 'مناطق الشحن',
            'show' => 'عرض مناطق الشحن',
            'create' => 'إنشاء مناطق الشحن',
            'update' => 'تحديث مناطق الشحن',
            'destroy' => 'حذف مناطق الشحن',
            'created-successfully' => 'تم إنشاء منطقة الشحن بنجاح.',
            'updated-successfully' => 'تم تحديث منطقة الشحن بنجاح.',
            'deleted-successfully' => 'تم حذف منطقة الشحن بنجاح.',
        ],
        'methods' => [
            'methods' => 'طرق الشحن',
            'show' => 'عرض طرق الشحن',
            'create' => 'إنشاء طرق الشحن',
            'update' => 'تحديث طرق الشحن',
            'destroy' => 'حذف طرق الشحن',
            'created-successfully' => 'تم إنشاء طريقة الشحن بنجاح.',
            'updated-successfully' => 'تم تحديث طريقة الشحن بنجاح.',
            'deleted-successfully' => 'تم حذف طريقة الشحن بنجاح.',
        ],
        'rates' => [
            'rates' => 'أسعار الشحن',
            'show' => 'عرض أسعار الشحن',
            'create' => 'إنشاء أسعار الشحن',
            'update' => 'تحديث أسعار الشحن',
            'destroy' => 'حذف أسعار الشحن',
            'created-successfully' => 'تم إنشاء سعر الشحن بنجاح.',
            'updated-successfully' => 'تم تحديث سعر الشحن بنجاح.',
            'deleted-successfully' => 'تم حذف سعر الشحن بنجاح.',
        ],
        'shipments' => [
            'shipments' => 'الشحنات',
            'show' => 'عرض الشحنات',
            'update' => 'تحديث الشحنات',
            'tracking' => 'إدارة تتبع الشحنات',
            'events' => 'إضافة أحداث الشحن',
            'updated-successfully' => 'تم تحديث الشحنة بنجاح.',
            'tracking-added' => 'تمت إضافة معلومات التتبع بنجاح.',
            'event-added' => 'تمت إضافة حدث الشحن بنجاح.',
        ],
    ],
    'vendor' => [
        'shipments' => [
            'shipments' => 'شحناتي',
            'show' => 'عرض شحناتي',
            'create' => 'إنشاء الشحنات',
            'tracking' => 'إدارة تتبع الشحنات',
            'events' => 'إضافة أحداث الشحن',
            'created-successfully' => 'تم إنشاء الشحنة بنجاح.',
            'updated-successfully' => 'تم تحديث الشحنة بنجاح.',
            'tracking-added' => 'تمت إضافة معلومات التتبع بنجاح.',
            'event-added' => 'تمت إضافة حدث الشحن بنجاح.',
        ],
    ],
    'user' => [
        'shipments' => [
            'shipments' => 'شحناتي',
            'tracking' => 'تتبع الشحنة',
        ],
    ],
    'errors' => [
        'not-found' => 'السجل غير موجود.',
        'invalid-regionable' => 'المنطقة المحددة غير موجودة.',
        'zone-not-resolved' => 'لا توجد منطقة شحن تطابق عنوان الوجهة.',
        'vendor-not-authorized' => 'السجل غير موجود.',
    ],
    'enums' => [
        'method_type' => [
            'flat_rate' => 'سعر ثابت',
            'weight_based' => 'حسب الوزن',
            'free' => 'مجاني',
            'pickup' => 'استلام',
        ],
        'shipment_status' => [
            'pending' => 'قيد الانتظار',
            'picked' => 'تم التحضير',
            'packed' => 'تم التغليف',
            'dispatched' => 'تم الشحن',
            'in_transit' => 'في الطريق',
            'delivered' => 'تم التوصيل',
            'returned' => 'تم الإرجاع',
        ],
    ],
];
