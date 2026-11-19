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
        'bulk-created' => 'تم إنشاء قواعد العمولة.',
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
        'capture-ineligible' => 'يتطلب تسجيل العمولة طلبًا أصليًا مؤكدًا.',
        'export-queued' => 'تم وضع تصدير كشف حساب البائع في قائمة الانتظار.',
    ],
    'adjustments' => [
        'list-retrieved' => 'تم جلب تسويات العمولة.',
        'created' => 'تم إنشاء تسوية العمولة.',
        'already-recorded' => 'تم تسجيل تسوية العمولة هذه مسبقًا.',
        'request-conflict' => 'مفتاح الطلب هذا مرتبط مسبقًا بتفاصيل تسوية مختلفة.',
        'not-found' => 'تسوية العمولة غير موجودة.',
    ],

    'errors' => [
        'configuration-missing' => 'لا يوجد إعداد عمولة يحدد نسبة لهذا البائع.',
        'ambiguous-rule' => 'توجد قاعدتان مفعّلتان أو أكثر لهما الأولوية ونطاق التطبيق نفسيهما.',
        'invalid-tenant-relationship' => 'السجل المحدد (:model) لا يتبع المتجر الحالي.',
        'rule-window-overlap' => 'تتداخل الفترة مع القاعدة رقم :id التي لها نفس النطاق والعملة والأولوية.',
        'rule-invalid-window' => 'يجب أن يأتي وقت الانتهاء بعد وقت البدء.',
        'rule-invalid-datetime' => 'أدخل تاريخًا ووقتًا صحيحين مع إزاحة عن التوقيت العالمي المنسق.',
        'rule-backdated' => 'اختر وقتًا حاليًا أو مستقبليًا لشروط القاعدة الجديدة.',
        'rule-replacement-requires-future' => 'يجب تحديد وقت بدء مستقبلي للقاعدة البديلة.',
        'rule-invalid-replacement' => 'يجب أن تكون القاعدة السابقة نشطة وسارية عند بدء البديل، وأن تتطابق معه في النطاق والعملة والأولوية.',
        'rule-linked-window' => 'وقت البدء والنطاق وحالة التفعيل للقاعدة المرتبطة ثابتة للحفاظ على التغيير المجدول.',
        'rule-history-locked' => 'هذه الشروط سارية بالفعل. جدول قاعدة بديلة لتغيير الرسوم المستقبلية.',
        'rule-invalid-amount' => 'أدخل مبلغًا غير سالب لا يتجاوز منزلتين عشريتين.',
        'rule-invalid-currency' => 'اختر عملة موجودة.',
        'rule-currency-required' => 'اختر عملة هذه الرسوم.',
        'rule-extra-flat-percentage-only' => 'يمكن إضافة مبلغ ثابت منفصل إلى قاعدة النسبة المئوية فقط.',
        'rule-in-use' => 'لا يمكن حذف قاعدة العمولة لأنها مستخدمة في سجلات سابقة.',
        'duplicate-commission' => 'يوجد سجل عمولة لهذا البند بالفعل.',
        'reversal-exceeds-commission' => 'إجمالي مبالغ عكس العمولة سيتجاوز العمولة الأصلية.',
        'settled-immutable' => 'لا يمكن تعديل عمولة تمت تسويتها. سجّل تعديلًا تعويضيًا.',
        'unsupported-currency-precision' => 'دقة العملة بخلاف منزلتين عشريتين غير مدعومة.',
        'validation-error-message' => 'البيانات المقدمة غير صالحة.',
    ],
];
