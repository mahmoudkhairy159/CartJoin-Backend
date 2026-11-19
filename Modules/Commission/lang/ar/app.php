<?php

declare(strict_types=1);

return [
    'rule-type' => [
        'percentage' => 'نسبة مئوية',
        'fixed' => 'مبلغ ثابت',
    ],
    'rule-status' => [
        'active' => 'نشط',
        'inactive' => 'غير نشط',
    ],
    'rule-scope' => [
        'tenant' => 'على مستوى المتجر',
        'vendor' => 'البائع',
        'category' => 'الفئة',
        'product' => 'المنتج',
    ],
    'commission-status' => [
        'pending' => 'قيد الانتظار',
        'available' => 'متاح',
        'settled' => 'تمت التسوية',
        'reversed' => 'معكوس',
    ],
    'adjustment-type' => [
        'refund' => 'استرداد',
        'return' => 'مرتجع',
        'correction' => 'تصحيح',
        'goodwill' => 'تعويض تقديري',
        'manual' => 'يدوي',
    ],
    'resolution-source' => [
        'product-rule' => 'قاعدة منتج',
        'category-rule' => 'قاعدة فئة',
        'vendor-rule' => 'قاعدة بائع',
        'tenant-rule' => 'قاعدة المتجر',
        'vendor-contract' => 'عقد البائع',
        'platform-default' => 'الافتراضي للمنصة',
        'config-default' => 'الإعداد الافتراضي',
    ],
    'tax-treatment' => [
        'exclusive' => 'غير شامل الضريبة',
        'inclusive' => 'شامل الضريبة',
        'inherit' => 'اتباع إعدادات ضريبة المتجر',
    ],

    'acl' => [
        'groups' => [
            'commission-rules' => 'قواعد العمولة',
            'commissions' => 'العمولات',
            'commission-adjustments' => 'تسويات العمولة',
        ],
        'commission' => [
            'manage' => 'إدارة قواعد العمولة',
            'show' => 'عرض العمولات',
            'adjust' => 'تسجيل تسويات عمولة يدوية',
            'report' => 'عرض تقارير العمولة',
        ],
    ],

    'rules' => [
        'list-retrieved' => 'تم جلب قواعد العمولة.',
        'retrieved' => 'تم جلب قاعدة العمولة.',
        'created' => 'تم إنشاء قاعدة العمولة.',
        'updated' => 'تم تحديث قاعدة العمولة.',
        'deleted' => 'تم حذف قاعدة العمولة.',
        'activated' => 'تم تفعيل قاعدة العمولة.',
        'deactivated' => 'تم إلغاء تفعيل قاعدة العمولة.',
        'not-found' => 'قاعدة العمولة غير موجودة.',
    ],
    'commissions' => [
        'list-retrieved' => 'تم جلب العمولات.',
        'retrieved' => 'تم جلب العمولة.',
        'preview' => 'معاينة العمولة (غير ملزمة).',
        'preview-non-binding' => 'تُحسب العمولة الفعلية عند تحصيل الدفع، حسب بيانات عناصر الطلب المحفوظة.',
        'not-found' => 'العمولة غير موجودة.',
        'capture-started' => 'تم بدء تسجيل العمولة.',
        'export-queued' => 'تم وضع تصدير كشف حساب البائع في قائمة الانتظار.',
    ],
    'adjustments' => [
        'list-retrieved' => 'تم جلب تسويات العمولة.',
        'created' => 'تم إنشاء تسوية العمولة.',
        'already-recorded' => 'تم تسجيل تسوية العمولة هذه مسبقًا.',
        'not-found' => 'تسوية العمولة غير موجودة.',
    ],

    'errors' => [
        'configuration-missing' => 'لا يوجد إعداد عمولة يحدد نسبة لهذا البائع.',
        'ambiguous-rule' => 'توجد قاعدتان مفعّلتان أو أكثر لهما الأولوية ونطاق التطبيق نفسيهما.',
        'invalid-tenant-relationship' => 'السجل المحدد (:model) لا يتبع المتجر الحالي.',
        'rule-in-use' => 'لا يمكن حذف قاعدة العمولة لأنها مستخدمة في سجلات سابقة.',
        'duplicate-commission' => 'يوجد سجل عمولة لهذا البند بالفعل.',
        'reversal-exceeds-commission' => 'إجمالي مبالغ عكس العمولة سيتجاوز العمولة الأصلية.',
        'settled-immutable' => 'لا يمكن تعديل عمولة تمت تسويتها. سجّل تعديلًا تعويضيًا.',
        'unsupported-currency-precision' => 'دقة العملة بخلاف منزلتين عشريتين غير مدعومة.',
        'validation-error-message' => 'البيانات المقدمة غير صالحة.',
    ],
];
