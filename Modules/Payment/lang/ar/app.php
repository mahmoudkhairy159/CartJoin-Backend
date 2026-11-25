<?php

declare(strict_types=1);

return [
    'payment-attempt-unresolved' => 'يجب تسوية محاولة الدفع الحالية قبل بدء محاولة أخرى.',
    'payment-terms-frozen' => 'لا يمكن تغيير شروط الدفع بعد الإرسال. تواصل مع المتجر لتسوية التحصيل الحالي.',
    'apple-pay-unavailable' => 'آبل باي غير متاح لهذا المتجر.',
    'missing-gateway-config' => 'مفاتيح إعداد بوابة الدفع المطلوبة غير مكتملة: :keys.',
    'replace-unreadable-gateway-config' => 'استبدل بيانات اعتماد بوابة الدفع التي تعذرت قراءتها قبل تفعيل طريقة الدفع هذه.',
    'gateway-credentials-in-use' => 'انتظر انتهاء محاولات الدفع المعلقة قبل استبدال بيانات الاعتماد هذه.',
    'gateway-configuration-changed' => 'تغير إعداد طريقة الدفع. حدّث طرق الدفع المتاحة وحاول مرة أخرى.',
    'integration-id-invalid' => 'أدخل رقم ربط Paymob أكبر من صفر.',
    'test' => [
        'unavailable' => 'محاكاة الدفع غير متاحة لهذه الدفعة.',
        'invalid' => 'اختر حدث محاكاة ونتيجة صالحين.',
        'conflict' => 'تم تسجيل نتيجة مختلفة لحدث المحاكاة هذا.',
        'finished' => 'انتهت هذه الدفعة التجريبية. ابدأ محاولة دفع جديدة عند الحاجة.',
        'refund-unavailable' => 'لا يوجد استرداد تجريبي بانتظار التأكيد لهذه الدفعة.',
        'refund-finished' => 'انتهى هذا الاسترداد التجريبي بالفعل.',
        'refund-failure-reason' => 'أبلغ محول الاختبار عن فشل الاسترداد.',
    ],

    'payment-status' => [
        'pending' => 'قيد الانتظار',
        'awaiting-confirmation' => 'في انتظار التأكيد',
        'pending-approval' => 'بانتظار الموافقة',
        'paid' => 'مدفوع',
        'failed' => 'فشل',
        'refunded' => 'تم استرداد المبلغ',
        'partial-refund' => 'استرداد جزئي',
        'expired' => 'منتهي',
    ],

    'payment-intent-status' => [
        'pending' => 'قيد الانتظار',
        'processing' => 'قيد المعالجة',
        'requires-action' => 'يتطلب إجراءً',
        'succeeded' => 'ناجح',
        'failed' => 'فشل',
        'cancelled' => 'ملغى',
    ],

    'gateway-kind' => [
        'online' => 'إلكتروني',
        'manual' => 'يدوي',
    ],

    'gateway-provider' => [
        'cod' => 'الدفع عند الاستلام',
        'bank-transfer' => 'تحويل بنكي',
        'paymob' => 'باي موب',
        'stripe' => 'سترايب',
        'tap' => 'تاب',
        'system-credit' => 'رصيد النظام',
    ],

    'payment-gateways' => [
        'created-successfully' => 'تم إنشاء بوابة الدفع بنجاح.',
        'updated-successfully' => 'تم تحديث بوابة الدفع بنجاح.',
        'deleted-successfully' => 'تم حذف بوابة الدفع بنجاح.',
        'not-found' => 'بوابة الدفع غير موجودة.',
        'provider-already-configured' => 'مزود خدمة الدفع هذا مُعدّ بالفعل في متجرك.',
        'provider-immutable' => 'لا يمكن تغيير حقل المزود بعد الإنشاء.',
    ],

    'payment-proof' => [
        'unavailable' => 'إثبات الدفع غير متاح.',
        'upload-success' => 'تم رفع إثبات الدفع بنجاح.',
        'proof-required' => 'ملف الإثبات مطلوب.',
        'proof-must-be-image' => 'يجب أن يكون الإثبات صورة أو ملف PDF.',
        'proof-invalid-format' => 'يجب أن يكون الإثبات ملفًا من النوع: jpg، jpeg، png، webp، pdf.',
        'proof-too-large' => 'لا يجب أن يتجاوز حجم الإثبات 5 ميجابايت.',
    ],

    'manual-capture' => [
        'approved' => 'تم اعتماد تحصيل الدفعة يدويًا.',
        'rejected' => 'تم رفض التحصيل اليدوي للدفعة.',
        'approve-unavailable' => 'لا يمكن اعتماد هذه الدفعة في حالتها الحالية. حدّث القائمة وراجع الدفعة.',
        'reject-unavailable' => 'لا يمكن رفض هذه الدفعة في حالتها الحالية. حدّث القائمة وراجع الدفعة.',
        'reason-required' => 'سبب الرفض مطلوب.',
        'reason-too-long' => 'لا يجب أن يتجاوز سبب الرفض 1000 حرف.',
    ],

    'notifications' => [
        'proof-rejected-title' => 'تم رفض إثبات الدفع',
        'proof-rejected-message' => 'تم رفض إثبات الدفع للطلب :order. السبب هو :reason. ارفع إثباتًا جديدًا للمتابعة.',
        'proof-rejected-invoice-message' => 'تم رفض إثبات الدفع للفاتورة :invoice. السبب هو :reason. ارفع إثباتًا جديدًا للمتابعة.',
    ],

    'payment' => [
        'initiated' => 'تم بدء عملية الدفع.',
        'invalid-gateway' => 'طريقة الدفع المحددة غير مدعومة.',
        'gateway-unavailable' => 'طريقة الدفع المحددة غير متاحة لهذا المتجر.',
        'no-gateway-configured' => 'لا توجد طريقة دفع متاحة لهذا المتجر.',
    ],

    'webhook' => [
        'received' => 'تم استلام إشعار Webhook.',
        'empty-payload' => 'إشعار Webhook لا يحتوي على بيانات.',
        'rejected' => 'تم رفض إشعار Webhook.',
        'replay-dispatched' => 'طابق الحدث المخزَّن عملية دفع وتم إدراجه في قائمة المعالجة.',
        'replay-unmatched' => 'لم يطابق الحدث المخزَّن أي عملية دفع حتى الآن.',
    ],

    'tenant-acl' => [
        'payment-gateways' => [
            'payment-gateways' => 'بوابات الدفع',
            'show' => 'عرض بوابات الدفع',
            'create' => 'إنشاء بوابات الدفع',
            'update' => 'تحديث بوابات الدفع',
            'destroy' => 'حذف بوابات الدفع',
        ],
        'payments' => [
            'payments' => 'المدفوعات',
            'show' => 'عرض المدفوعات',
            'capture-confirm' => 'تأكيد التحصيل اليدوي',
        ],
    ],

    'acl' => [
        'payments' => [
            'payments' => 'المدفوعات',
            'transactions-show' => 'عرض معاملات الدفع',
            'gateways-manage' => 'إدارة بوابات الدفع',
            'export' => 'تصدير المدفوعات',
        ],
    ],

];
