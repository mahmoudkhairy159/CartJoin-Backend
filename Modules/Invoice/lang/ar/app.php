<?php

declare(strict_types=1);

return [
    'credit-note' => ['shipping' => 'استرداد تكلفة الشحن'],

    'credit-note-source' => [
        'refund' => 'استرداد',
        'order-cancellation' => 'إلغاء طلب',
    ],

    'notifications' => [
        'invoice-available' => [
            'subject' => 'فاتورتك :number متاحة',
            'line' => 'فاتورتك متاحة. **`:number`**',
        ],
    ],

    'invoices' => [
        'list-retrieved' => 'تم جلب الفواتير.',
        'retrieved' => 'تم جلب الفاتورة.',
        'cancelled' => 'تم إلغاء الفاتورة.',
        'not-ready' => 'ملف الفاتورة بصيغة PDF غير جاهز بعد.',
        'export-queued' => 'تمت جدولة تصدير الفواتير.',
    ],

    // Checkout owns the buyer's POST /api/user/v1/checkout surface: one
    // checkout issues one umbrella invoice over N vendor-split orders.
    'checkout' => [
        'shipping-reselect' => 'اختر طريقة شحن متاحة لهذا العنوان.',
        'payment-failed' => 'تم إنشاء طلبك. تحقق من حالة الدفع قبل اتخاذ أي إجراء آخر.',
        'recover' => 'تحقق من طلبك السابق أو حدّث سلة التسوق قبل تقديم الطلب.',
        'quote-changed' => 'تغيّر إجمالي طلبك. راجع الإجمالي المحدّث قبل إتمام الطلب.',
        'contract-loyalty' => 'أزل استبدال نقاط الولاء لإتمام الشراء بالسعر التعاقدي.',
        'quote-required' => 'راجع الإجمالي الحالي قبل إتمام الطلب.',
        'flash-payment-expired' => 'انتهت مهلة الدفع للاستفادة من العرض لفترة محدودة. ابدأ طلبًا جديدًا للاطلاع على الأسعار الحالية.',
        'flash-payment-pending' => 'الدفع قيد المعالجة أو المراجعة. لا يمكن إلغاء الطلب الآن.',
        'shipping-unavailable' => 'أسعار الشحن غير متاحة مؤقتًا. يرجى إعادة المحاولة.',
        'success' => 'تم تسجيل طلبك.',
        'payment-unavailable' => 'تم تسجيل طلبك، لكن لا توجد طريقة دفع متاحة حاليًا. تواصل مع الدعم للمساعدة.',
        'idempotency-key-required' => 'ترويسة Idempotency-Key مطلوبة.',
        'idempotency-key-too-long' => 'يجب ألا تتجاوز ترويسة Idempotency-Key 255 حرفًا.',
        'validation-failed' => 'راجع البيانات اللازمة لإتمام الطلب.',
        'cart-empty' => 'سلة التسوق فارغة.',
        'no-cart-found' => 'لا توجد سلة تسوق نشطة.',
        'shipping-address-required' => 'عنوان الشحن مطلوب.',
        'billing-address-required' => 'عنوان الفوترة مطلوب.',
    ],

    'credit-notes' => [
        'list-retrieved' => 'تم جلب إشعارات الدائن.',
        'retrieved' => 'تم جلب إشعار الدائن.',
    ],

    'invoice-settings' => [
        'retrieved' => 'تم جلب إعدادات الفواتير.',
        'updated' => 'تم تحديث إعدادات الفواتير.',
    ],

    'sequences' => [
        'integrity-retrieved' => 'تم جلب تقرير التحقق من تسلسل أرقام الفواتير.',
    ],

    'invoice-status' => [
        'draft' => 'مسودة',
        'issued' => 'صادرة',
        'paid' => 'مدفوعة',
        'partially-paid' => 'مدفوعة جزئياً',
        'cancelled' => 'ملغاة',
        'credited' => 'صدر إشعار دائن بالقيمة كاملة',
        'partially-credited' => 'صدر إشعار دائن بجزء من القيمة',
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
        'resolve-child-orders' => 'ألغِ الطلبات المرتبطة قبل إلغاء هذه الفاتورة.',
        'not-found' => 'الفاتورة غير موجودة.',
        'credit-note-not-found' => 'إشعار الدائن غير موجود.',
        'not-cancellable' => 'يمكن إلغاء الفواتير في حالة المسودة أو الصادرة فقط.',
        'not-finalizable' => 'يمكن إصدار الفاتورة النهائية من حالة المسودة فقط.',
        'not-creditable' => 'لا يمكن تسوّى هذه الفاتورة بإشعار دائن بعد.',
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
