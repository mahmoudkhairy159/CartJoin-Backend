<?php

declare(strict_types=1);

return [

    'returns' => [
        'list-retrieved' => 'تم استرجاع طلبات الإرجاع.',
        'retrieved' => 'تم استرجاع طلب الإرجاع.',
        'eligibility-retrieved' => 'تم استرجاع أهلية الإرجاع.',
        'preview-generated' => 'تم إنشاء معاينة الإرجاع.',
        'created' => 'تم إرسال طلب الإرجاع.',
        'updated' => 'تم تحديث طلب الإرجاع.',
        'approved' => 'تمت الموافقة على الإرجاع.',
        'rejected' => 'تم رفض الإرجاع.',
        'received' => 'تم تسجيل استلام الإرجاع.',
        'restocked' => 'تمت إعادة الأصناف المؤهلة إلى المخزون.',
        'refunded' => 'تم بدء استرداد المبلغ لهذا الإرجاع.',
        'inspected' => 'تم تسجيل الفحص.',
        'shipment-attached' => 'تم تسجيل شحنة الإرجاع.',
        'policy-retrieved' => 'تم استرجاع سياسة الإرجاع.',
        'feature-unavailable' => 'طريقة الاسترداد المطلوبة غير متاحة حالياً.',
    ],

    'return-status' => [
        'pending' => 'قيد الانتظار',
        'approved' => 'تمت الموافقة',
        'rejected' => 'مرفوض',
        'received' => 'تم الاستلام',
        'restocked' => 'أعيد للمخزون',
        'refunded' => 'تم الاسترداد',
        'exchanged' => 'تم الاستبدال',
    ],

    'return-item-condition' => [
        'new' => 'جديد',
        'good' => 'جيد',
        'damaged' => 'تالف',
        'unusable' => 'غير صالح للاستخدام',
    ],

    'refund-method' => [
        'original-payment' => 'وسيلة الدفع الأصلية',
        'store-credit' => 'رصيد المتجر',
        'exchange' => 'استبدال',
    ],

    'vendor-recommendation' => [
        'approve' => 'التوصية بالموافقة',
        'reject' => 'التوصية بالرفض',
    ],

    'errors' => [
        'not-found' => 'طلب الإرجاع غير موجود.',
        'ineligible' => 'هذا الطلب غير مؤهل للإرجاع.',
        'order-missing' => 'الطلب المرتبط بهذا الإرجاع لم يعد موجوداً.',
        'nothing-to-refund' => 'لا توجد كميات مفحوصة قابلة للاسترداد.',
        'shipment-not-allowed' => 'لا يمكن تسجيل شحنة الإرجاع إلا بعد الموافقة على الطلب.',
    ],

    'acl' => [
        'returns' => [
            'returns' => 'المرتجعات',
            'show' => 'عرض المرتجعات',
        ],
    ],

    'tenant-acl' => [
        'returns' => [
            'returns' => 'المرتجعات',
            'show' => 'عرض المرتجعات',
            'update' => 'تعديل المرتجعات',
            'approve' => 'الموافقة على المرتجعات',
            'reject' => 'رفض المرتجعات',
            'mark-received' => 'تسجيل استلام المرتجعات',
            'restock' => 'إعادة المرتجعات للمخزون',
            'refund' => 'استرداد المرتجعات',
            'policy-manage' => 'إدارة سياسة الإرجاع',
        ],
    ],

    'vendor-acl' => [
        'returns' => [
            'returns' => 'المرتجعات',
            'show' => 'عرض المرتجعات',
            'inspect' => 'فحص المرتجعات',
        ],
    ],

];
