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
        'tenant' => 'على مستوى المستأجر',
        'vendor' => 'البائع',
        'category' => 'الفئة',
        'product' => 'المنتج',
    ],
    'commission-status' => [
        'pending' => 'قيد الانتظار',
        'available' => 'متاح',
        'settled' => 'تم التسوية',
        'reversed' => 'معكوس',
    ],
    'adjustment-type' => [
        'refund' => 'استرداد',
        'return' => 'مرتجع',
        'correction' => 'تصحيح',
        'goodwill' => 'حسن نية',
        'manual' => 'يدوي',
    ],
    'resolution-source' => [
        'product-rule' => 'قاعدة منتج',
        'category-rule' => 'قاعدة فئة',
        'vendor-rule' => 'قاعدة بائع',
        'tenant-rule' => 'قاعدة مستأجر',
        'vendor-contract' => 'عقد البائع',
        'platform-default' => 'الافتراضي للمنصة',
        'config-default' => 'الافتراضي للإعداد',
    ],
    'tax-treatment' => [
        'exclusive' => 'الضريبة غير شاملة',
        'inclusive' => 'الضريبة شاملة',
        'inherit' => 'وراثة وضع ضريبة المستأجر',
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
        'list-retrieved' => 'تم استرداد قواعد العمولة.',
        'retrieved' => 'تم استرداد قاعدة العمولة.',
        'created' => 'تم إنشاء قاعدة العمولة.',
        'updated' => 'تم تحديث قاعدة العمولة.',
        'deleted' => 'تم حذف قاعدة العمولة.',
        'activated' => 'تم تفعيل قاعدة العمولة.',
        'deactivated' => 'تم إلغاء تفعيل قاعدة العمولة.',
        'not-found' => 'قاعدة العمولة غير موجودة.',
    ],
    'commissions' => [
        'list-retrieved' => 'تم استرداد العمولات.',
        'retrieved' => 'تم استرداد العمولة.',
        'preview' => 'معاينة العمولة (غير ملزمة).',
        'preview-non-binding' => 'يُحسب العمول الفعلي من لقطات عناصر الطلب المجمدة عند الالتقاط.',
        'not-found' => 'العمولة غير موجودة.',
        'capture-started' => 'تم بدء التقاط العمولة.',
        'export-queued' => 'تم وضع تصدير كشف حساب البائع في قائمة الانتظار.',
    ],
    'adjustments' => [
        'list-retrieved' => 'تم استرداد تسويات العمولة.',
        'created' => 'تم إنشاء تسوية العمولة.',
        'already-recorded' => 'تم تسجيل تسوية العمولة هذه مسبقًا.',
        'not-found' => 'تسوية العمولة غير موجودة.',
    ],

    'errors' => [
        'configuration-missing' => 'لا يوجد إعداد عمولة يحدد نسبة لهذا البائع.',
        'ambiguous-rule' => 'قاعدتان نشطتان أو أكثر متعادلتان في الأولوية والتحديد.',
        'invalid-tenant-relationship' => 'المرجع المحدد لا ينتمي للمستأجر الحالي.',
        'rule-in-use' => 'قاعدة العمولة مشار إليها بسجلات عمولة تاريخية ولا يمكن حذفها.',
        'duplicate-commission' => 'يوجد سجل عمولة لهذا البند بالفعل.',
        'reversal-exceeds-commission' => 'العكس التراكمي سيتجاوز مبلغ العمولة الأصلي.',
        'settled-immutable' => 'سجل العمولة المسوى غير قابل للتعديل؛ سجل تسوية تعويضية بدلاً من ذلك.',
        'unsupported-currency-precision' => 'دقة العملة بخلاف منزلتين عشريتين غير مدعومة.',
        'validation-error-message' => 'البيانات المقدمة غير صالحة.',
    ],
];
