<?php

declare(strict_types=1);

return [
    'flash-sales' => [
        'created-successfully' => 'تم إنشاء العرض الخاطف بنجاح.',
        'updated-successfully' => 'تم تحديث العرض الخاطف بنجاح.',
        'deleted-successfully' => 'تم حذف العرض الخاطف بنجاح.',
        'activated-successfully' => 'تم تفعيل العرض الخاطف بنجاح.',
        'ended-successfully' => 'تم إنهاء العرض الخاطف بنجاح.',
        'cancelled-successfully' => 'تم إلغاء العرض الخاطف بنجاح.',
        'invalid-status-transition' => 'انتقال الحالة غير صالح لهذا العرض الخاطف.',
        'status' => [
            'draft' => 'مسودة',
            'active' => 'نشط',
            'ended' => 'منتهي',
            'cancelled' => 'ملغي',
        ],
    ],
    'flash-sale-products' => [
        'created-successfully' => 'تمت إضافة المنتج إلى العرض الخاطف بنجاح.',
        'deleted-successfully' => 'تمت إزالة المنتج من العرض الخاطف بنجاح.',
        'already-exists' => 'هذا المتغير مسجل بالفعل في العرض الخاطف.',
        'sale-price-must-be-lower' => 'يجب أن يكون سعر البيع أقل من السعر العادي للمتغير.',
        'variant-in-active-flash-sale' => 'هذا المتغير مسجل بالفعل في عرض خاطف نشط.',
    ],
    'admin' => [
        'flash_sales' => [
            'flash_sales' => 'العروض الخاطفة',
            'show' => 'عرض العروض الخاطفة',
            'update' => 'تعديل العروض الخاطفة',
        ],
    ],
    'tenant' => [
        'flash_sales' => [
            'flash_sales' => 'العروض الخاطفة',
            'show' => 'عرض العروض الخاطفة',
            'create' => 'إنشاء عرض خاطف',
            'update' => 'تعديل العرض الخاطف',
            'destroy' => 'حذف العرض الخاطف',
            'activate' => 'تفعيل العرض الخاطف',
            'end' => 'إنهاء العرض الخاطف',
            'cancel' => 'إلغاء العرض الخاطف',
        ],
    ],
];
