<?php

declare(strict_types=1);

return [

    'notifications' => [
        'invoice-available' => [
            'subject' => 'فاتورتك :number متاحة',
            'line' => 'فاتورتك متاحة. **`:number`**',
        ],
    ],

    'invoices' => [
        'list-retrieved' => 'تم استرجاع الفواتير.',
        'retrieved' => 'تم استرجاع الفاتورة.',
        'cancelled' => 'تم إلغاء الفاتورة.',
        'not-ready' => 'ملف الفاتورة غير جاهز بعد.',
        'export-queued' => 'تمت جدولة تصدير الفواتير.',
    ],

    // Checkout owns the buyer's POST /api/user/v1/checkout surface: one
    // checkout issues one umbrella invoice over N vendor-split orders.
    'checkout' => [
        'shipping-reselect' => 'اختر طريقة شحن متاحة لهذا العنوان.',
        'shipping-unavailable' => 'أسعار الشحن غير متاحة مؤقتًا. يرجى إعادة المحاولة.',
        'success' => 'تم إنشاء الطلب بنجاح.',
        'payment-unavailable' => 'تم إنشاء طلبك، ولكن تعذّر بدء عملية الدفع لعدم توفر وسيلة دفع حالياً. يرجى التواصل مع الدعم.',
        'idempotency-key-required' => 'ترويسة Idempotency-Key مطلوبة.',
        'validation-failed' => 'فشل التحقق من بيانات إتمام الطلب.',
        'cart-empty' => 'سلة التسوق فارغة.',
        'no-cart-found' => 'لا توجد سلة تسوق نشطة.',
        'shipping-address-required' => 'عنوان الشحن مطلوب.',
        'billing-address-required' => 'عنوان الفوترة مطلوب.',
    ],

    'credit-notes' => [
        'list-retrieved' => 'تم استرجاع إشعارات الدائن.',
        'retrieved' => 'تم استرجاع إشعار الدائن.',
    ],

    'invoice-settings' => [
        'retrieved' => 'تم استرجاع إعدادات الفواتير.',
        'updated' => 'تم تحديث إعدادات الفواتير.',
    ],

    'sequences' => [
        'integrity-retrieved' => 'تم استرجاع تقرير تكامل ترقيم الفواتير.',
    ],

    'invoice-status' => [
        'draft' => 'مسودة',
        'issued' => 'صادرة',
        'paid' => 'مدفوعة',
        'partially-paid' => 'مدفوعة جزئياً',
        'cancelled' => 'ملغاة',
        'credited' => 'مقيدة بالكامل',
        'partially-credited' => 'مقيدة جزئياً',
    ],

    'invoice-series' => [
        'standard' => 'قياسي',
        'credit-note' => 'إشعار دائن',
        'proforma' => 'أولية',
    ],

    'invoice-numbering-reset' => [
        'never' => 'أبداً',
        'yearly' => 'سنوياً',
        'monthly' => 'شهرياً',
    ],

    'errors' => [
        'not-found' => 'الفاتورة غير موجودة.',
        'credit-note-not-found' => 'إشعار الدائن غير موجود.',
        'not-cancellable' => 'يمكن إلغاء الفواتير في حالة المسودة أو الصادرة فقط.',
    ],

    'acl' => [
        'invoices' => [
            'invoices' => 'الفواتير',
            'show' => 'عرض الفواتير',
            'export' => 'تصدير الفواتير',
        ],
    ],

    'tenant-acl' => [
        'invoices' => [
            'invoices' => 'الفواتير',
            'show' => 'عرض الفواتير',
            'issue' => 'إصدار الفواتير',
            'cancel' => 'إلغاء الفواتير',
            'export' => 'تصدير الفواتير',
        ],
        'credit-notes' => [
            'credit-notes' => 'إشعارات الدائن',
            'show' => 'عرض إشعارات الدائن',
        ],
        'invoice-settings' => [
            'invoice-settings' => 'إعدادات الفواتير',
            'manage' => 'إدارة إعدادات الفواتير',
        ],
    ],

    'vendor-acl' => [
        'invoices' => [
            'invoices' => 'الفواتير',
            'show' => 'عرض الفواتير',
        ],
    ],

];
