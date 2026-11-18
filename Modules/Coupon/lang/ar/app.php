<?php

declare(strict_types=1);

return [
    'coupons' => [
        'created-successfully' => 'تم إنشاء الكوبون بنجاح.',
        'updated-successfully' => 'تم تحديث الكوبون بنجاح.',
        'deleted-successfully' => 'تم حذف الكوبون بنجاح.',
        'applied-successfully' => 'تم تطبيق الكوبون بنجاح.',
        'not-found' => 'الكوبون غير موجود.',
        'code-already-taken' => 'رمز الكوبون :code مستخدم بالفعل لهذا المستأجر.',
        'percentage-out-of-range' => 'لا يمكن أن تتجاوز قيمة كوبون النسبة المئوية 100.',
        'has-redemptions' => 'تم استخدام هذا الكوبون ولا يمكن حذفه.',
        'type' => [
            'percentage' => 'نسبة مئوية',
            'fixed' => 'مبلغ ثابت',
            'free_shipping' => 'شحن مجاني',
        ],
        'reason' => [
            'not_found' => 'رمز الكوبون هذا غير صالح.',
            'inactive' => 'هذا الكوبون لم يعد نشطاً.',
            'not_started' => 'هذا الكوبون غير صالح بعد.',
            'expired' => 'انتهت صلاحية هذا الكوبون.',
            'usage_limit_reached' => 'وصل هذا الكوبون إلى الحد الأقصى للاستخدام.',
            'per_user_limit_reached' => 'لقد استخدمت هذا الكوبون بالحد الأقصى المسموح لك.',
            'below_minimum_order' => 'طلبك لا يستوفي الحد الأدنى لقيمة هذا الكوبون.',
            'product_not_eligible' => 'هذا الكوبون لا ينطبق على المنتجات في سلتك.',
            'first_order_only' => 'هذا الكوبون صالح للطلب الأول فقط.',
            'not_stackable' => 'لا يمكن دمج هذا الكوبون مع خصم آخر.',
            'zero_discount' => 'هذا الكوبون لا يقلل من إجمالي طلبك.',
        ],
    ],
    'export' => [
        'no-coupons-found' => 'لا توجد كوبونات مطابقة للفلاتر المحددة.',
        'failed' => 'تعذر إنشاء ملف تصدير الكوبونات.',
    ],
    'redemptions' => [
        'status' => [
            'pending' => 'قيد الانتظار',
            'confirmed' => 'مؤكد',
            'released' => 'ملغى',
        ],
    ],
    'admin' => [
        'coupons' => [
            'coupons' => 'الكوبونات',
            'show' => 'عرض الكوبونات',
            'create' => 'إنشاء الكوبونات',
            'update' => 'تحديث الكوبونات',
            'destroy' => 'حذف الكوبونات',
            'redemptions-show' => 'عرض استخدامات الكوبونات',
            'export' => 'تصدير الكوبونات',
        ],
    ],
    'tenant' => [
        'coupons' => [
            'coupons' => 'الكوبونات',
            'show' => 'عرض الكوبونات',
            'create' => 'إنشاء الكوبونات',
            'update' => 'تحديث الكوبونات',
            'destroy' => 'حذف الكوبونات',
            'redemptions-show' => 'عرض استخدامات الكوبونات',
            'export' => 'تصدير الكوبونات',
        ],
    ],
];
