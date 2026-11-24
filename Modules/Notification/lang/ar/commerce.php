<?php

declare(strict_types=1);

return [
    'checkout_placed' => [
        'title' => 'تم استلام طلبك',
        'message' => 'استلمنا طلب الشراء. يمكنك متابعة طلباتك من حسابك.',
    ],
    'order_placed' => [
        'title' => 'تم استلام طلبك',
        'message' => 'استلمنا طلبك رقم :number.',
    ],
    'order_placed_staff' => [
        'title' => 'طلب جديد',
        'message' => 'تم تقديم الطلب رقم :number.',
    ],
    'order_confirmed' => [
        'title' => 'تم تأكيد الطلب',
        'message' => 'تم تأكيد طلبك رقم :number.',
    ],
    'order_cancelled' => [
        'title' => 'تم إلغاء الطلب',
        'message' => 'تم إلغاء طلبك رقم :number.',
    ],
    'refund_succeeded' => [
        'title' => 'تمت معالجة استرداد المبلغ',
        'message' => 'تمت معالجة استرداد مبلغ للطلب رقم :number.',
    ],
    'low_stock' => [
        'title' => 'المخزون منخفض',
        'message' => 'بلغ خيار المنتج رقم :variant حد المخزون المنخفض. الوحدات المتاحة: :available.',
    ],
    'invoice_available' => [
        'title' => 'الفاتورة جاهزة',
        'message' => 'الفاتورة رقم :number متاحة في حسابك.',
    ],
    'webhook_disabled' => [
        'title' => 'تم إيقاف إشعارات التكامل',
        'message' => 'تم إيقاف إشعارات التكامل رقم :id بعد تكرار فشل الإرسال. راجع إعداداتها في لوحة التحكم.',
    ],
];
