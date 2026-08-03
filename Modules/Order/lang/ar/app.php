<?php

return [
    'orders' => [
        'list-retrieved' => 'تم استرجاع الطلبات.',
        'retrieved' => 'تم استرجاع الطلب.',
        'status-updated' => 'تم تحديث حالة الطلب.',
        'note-added' => 'تمت إضافة ملاحظة إلى الطلب.',
        'confirmed' => 'تم تأكيد الطلب.',
        'failed' => 'فشل الطلب.',
        'cancelled' => 'تم إلغاء الطلب.',
        'export-started' => 'بدأ تصدير الطلبات.',
        'checkout-success' => 'تم إنشاء الطلب بنجاح.',
        'payment-unavailable' => 'تم إنشاء طلبك، ولكن تعذّر بدء عملية الدفع لعدم توفر وسيلة دفع حالياً. يرجى التواصل مع الدعم.',
    ],

    'checkout' => [
        'validation-failed' => 'فشل التحقق من الطلب.',
        'cart-empty' => 'سلة التسوق فارغة.',
        'no-cart-found' => 'لا توجد سلة تسوق نشطة.',
        'shipping-address-required' => 'عنوان الشحن مطلوب.',
        'billing-address-required' => 'عنوان الفوترة مطلوب.',
        'order-placed' => 'تم تقديم الطلب بنجاح.',
    ],

    'order-status' => [
        'pending' => 'معلق',
        'confirmed' => 'مؤكد',
        'processing' => 'قيد المعالجة',
        'shipped' => 'تم الشحن',
        'delivered' => 'تم التوصيل',
        'cancelled' => 'ملغى',
        'refund-requested' => 'طلب استرداد',
        'refunded' => 'مسترد',
    ],

    'payment-status' => [
        'pending' => 'معلق',
        'awaiting-confirmation' => 'بانتظار التأكيد',
        'pending-approval' => 'بانتظار الموافقة',
        'paid' => 'مدفوع',
        'failed' => 'فشل',
        'refunded' => 'مسترد',
        'partial-refund' => 'استرداد جزئي',
    ],

    'shipping-status' => [
        'pending' => 'معلق',
        'processing' => 'قيد المعالجة',
        'shipped' => 'تم الشحن',
        'delivered' => 'تم التوصيل',
        'returned' => 'مرتجع',
    ],

    'errors' => [
        'not-found' => 'الطلب غير موجود.',
        'invalid-status-transition' => 'انتقال حالة الطلب غير صالح.',
        'cancellation-restricted' => 'يمكن لمدير المتجر فقط إلغاء الطلب في هذه الحالة.',
    ],

    'notes' => [
        'internal' => 'ملاحظة داخلية.',
        'external' => 'ملاحظة عامة.',
    ],
];
