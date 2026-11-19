<?php

declare(strict_types=1);

return [
    'flash-sales' => [
        'created-successfully' => 'تم إنشاء العرض لفترة محدودة بنجاح.',
        'updated-successfully' => 'تم تحديث العرض لفترة محدودة بنجاح.',
        'deleted-successfully' => 'تم حذف العرض لفترة محدودة بنجاح.',
        'activated-successfully' => 'تم تفعيل العرض لفترة محدودة بنجاح.',
        'ended-successfully' => 'تم إنهاء العرض لفترة محدودة بنجاح.',
        'cancelled-successfully' => 'تم إلغاء العرض لفترة محدودة بنجاح.',
        'invalid-status-transition' => 'لا يمكن تغيير حالة العرض في هذه المرحلة.',
        'status' => [
            'draft' => 'مسودة',
            'active' => 'نشط',
            'ended' => 'منتهي',
            'cancelled' => 'ملغي',
        ],
    ],
    'flash-sale-products' => [
        'created-successfully' => 'تمت إضافة المنتج إلى العرض لفترة محدودة بنجاح.',
        'deleted-successfully' => 'تمت إزالة المنتج من العرض لفترة محدودة بنجاح.',
        'already-exists' => 'خيار المنتج هذا مضاف بالفعل إلى العرض لفترة محدودة.',
        'sale-price-must-be-lower' => 'يجب أن يكون سعر العرض أقل من السعر المعتاد لخيار المنتج.',
        'variant-in-active-flash-sale' => 'خيار المنتج هذا مضاف بالفعل إلى عرض نشط لفترة محدودة.',
    ],
    'admin' => [
        'flash_sales' => [
            'flash_sales' => 'عروض لفترة محدودة',
            'show' => 'عرض العروض لفترة محدودة',
            'update' => 'تعديل العروض لفترة محدودة',
        ],
    ],
    'tenant' => [
        'flash_sales' => [
            'flash_sales' => 'عروض لفترة محدودة',
            'show' => 'عرض العروض لفترة محدودة',
            'create' => 'إنشاء عرض لفترة محدودة',
            'update' => 'تعديل العرض لفترة محدودة',
            'destroy' => 'حذف العرض لفترة محدودة',
            'activate' => 'تفعيل العرض لفترة محدودة',
            'end' => 'إنهاء العرض لفترة محدودة',
            'cancel' => 'إلغاء العرض لفترة محدودة',
        ],
    ],
];
