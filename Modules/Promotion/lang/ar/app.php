<?php

declare(strict_types=1);

return [
    'invalid-condition-payload' => 'أدخل معرّفات منتجات أو فئات موجبة أو حداً أدنى موجباً للسلة حسب الشرط.',
    'invalid-reward-payload' => 'أدخل مبلغاً موجباً بمنزلتين عشريتين كحد أقصى. أقصى نسبة مئوية هي 100.',
    'promotions' => [
        'index-success' => 'تم استرجاع العروض بنجاح.',
        'create-success' => 'تم إنشاء العرض بنجاح.',
        'show-success' => 'تم استرجاع العرض بنجاح.',
        'update-success' => 'تم تحديث العرض بنجاح.',
        'delete-success' => 'تم حذف العرض بنجاح.',
        'activate-success' => 'تم تفعيل العرض بنجاح.',
        'activate-invalid-status' => 'يمكن تفعيل العروض المسودة فقط.',
        'overlap-conflict' => 'يتعارض هذا العرض مع عرض آخر نشط.',
        'status-must-be-draft-on-create' => 'يجب إنشاء العرض كمسودة؛ استخدم نقطة نهاية التفعيل لتفعيله.',
        'status-activate-via-endpoint' => 'لا يمكن تعيين حالة العرض إلى نشط مباشرة؛ استخدم نقطة نهاية التفعيل ليتم التحقق من التعارض.',
        'tenant-context-missing' => 'تعذر تحديد سياق المستأجر للمستخدم الحالي.',
        'not-found' => 'العرض غير موجود.',
    ],
    'status' => [
        'draft' => 'مسودة',
        'active' => 'نشط',
        'ended' => 'منتهي',
        'cancelled' => 'ملغى',
    ],
    'tenant' => [
        'promotions' => [
            'promotions' => 'العروض',
            'show' => 'عرض العروض',
            'create' => 'إنشاء العروض',
            'update' => 'تحديث العروض',
            'destroy' => 'حذف العروض',
        ],
    ],
];
