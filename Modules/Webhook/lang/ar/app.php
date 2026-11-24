<?php

declare(strict_types=1);

return [
    'unavailable-error-detail' => 'راجع حالة المحاولة لمزيد من التفاصيل.',
    'response-summary' => 'استجابة HTTP :status · :bytes بايت',
    'created' => 'تم إعداد إشعار Webhook. احفظ المفتاح السري الآن لأنك لن تتمكن من عرضه مرة أخرى.',
    'updated' => 'تم تحديث إشعار Webhook.',
    'deleted' => 'تم حذف إشعار Webhook.',
    'blocked' => 'تم حظر إشعار Webhook.',
    'unblocked' => 'تم إلغاء الحظر ويظل الإشعار غير نشط حتى يفعله المتجر.',
    'secret-rotated' => 'تم تغيير المفتاح السري. احفظه الآن لأنك لن تتمكن من عرضه مرة أخرى.',
    'test-queued' => 'تمت جدولة رسالة الاختبار.',
    'retry-queued' => 'تمت جدولة إعادة الإرسال.',
    'not-found' => 'إشعار Webhook أو عملية التسليم غير موجودة.',
    'validation-failed' => 'بيانات إشعار Webhook غير صالحة.',
    'errors' => [
        'verification-required' => 'أرسل اختباراً ناجحاً للتحقق من نقطة الاستقبال قبل تفعيلها.',
        'replay-expired' => 'انتهت مدة إعادة إرسال هذا التسليم.',
        'rotation-in-progress' => 'لا يزال مفتاح التوقيع السابق صالحاً. ألغِه قبل بدء فترة تداخل جديدة.',
        'replay-pending' => 'تمت جدولة إعادة إرسال لهذا التسليم بالفعل.',
        'replay-unavailable' => 'لم تعد إعادة إرسال هذه المحاولة متاحة.',
        'unsafe-url' => 'يسمح فقط بعناوين HTTPS العامة من دون بيانات اعتماد مضمنة.',
        'unsafe-port' => 'يجب استخدام منفذ HTTPS رقم 443.',
        'unresolved-host' => 'تعذّر العثور على عنوان الخادم الخاص بإشعار Webhook.',
        'private-address' => 'يشير اسم المضيف إلى عنوان خاص أو محجوز.',
        'blocked' => 'تم حظر إشعار Webhook بواسطة مسؤول المنصة.',
    ],
    'notifications' => [
        'delivery-exhausted' => 'استنفدت محاولة تسليم إشعار Webhook عمليات إعادة المحاولة التلقائية.',
        'disabled' => 'تم تعطيل إشعار Webhook بعد ثلاثة أيام من فشل التسليم المتواصل.'],
    'delivery-status' => [
        'pending' => 'قيد الانتظار', 'delivered' => 'تم التسليم', 'failed' => 'فشل',
        'exhausted' => 'نفدت محاولات الإرسال', 'cancelled' => 'ملغى',
    ],
    'attempt-trigger' => ['automatic' => 'تلقائي', 'manual' => 'يدوي', 'test' => 'اختبار'],
    'acl' => [
        'diagnostics' => 'عرض تشخيص بيانات إشعارات Webhook',
        'webhooks' => 'إشعارات Webhook', 'show' => 'عرض إشعارات Webhook', 'create' => 'إنشاء إشعارات Webhook',
        'update' => 'تحديث إشعارات Webhook', 'destroy' => 'حذف إشعارات Webhook', 'test' => 'اختبار إشعارات Webhook',
        'deliveries-show' => 'عرض عمليات التسليم', 'deliveries-retry' => 'إعادة محاولة التسليم',
        'block' => 'حظر إشعارات Webhook', 'unblock' => 'إلغاء حظر إشعارات Webhook',
    ],
];
