<?php

return [

    'invoices' => [
        'list-retrieved' => 'تم استرجاع الفواتير.',
        'retrieved' => 'تم استرجاع الفاتورة.',
        'cancelled' => 'تم إلغاء الفاتورة.',
        'not-ready' => 'ملف الفاتورة غير جاهز بعد.',
        'export-queued' => 'تمت جدولة تصدير الفواتير.',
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
