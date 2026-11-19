<?php

declare(strict_types=1);

return [

    'returns' => [
        'list-retrieved' => 'تم جلب طلبات الإرجاع.',
        'retrieved' => 'تم جلب طلب الإرجاع.',
        'eligibility-retrieved' => 'تم التحقق من إمكانية الإرجاع.',
        'preview-generated' => 'معاينة طلب الإرجاع جاهزة.',
        'created' => 'تم تقديم طلب الإرجاع.',
        'updated' => 'تم تحديث طلب الإرجاع.',
        'approved' => 'تمت الموافقة على الإرجاع.',
        'rejected' => 'تم رفض الإرجاع.',
        'received' => 'تم تسجيل استلام المنتجات المرتجعة.',
        'restocked' => 'تمت إعادة الأصناف المؤهلة إلى المخزون.',
        'refunded' => 'بدأت عملية استرداد المبلغ لهذا الإرجاع.',
        'inspected' => 'تم تسجيل الفحص.',
        'shipment-attached' => 'تم تسجيل شحنة الإرجاع.',
        'policy-retrieved' => 'تم جلب سياسة الإرجاع.',
        'feature-unavailable' => 'طريقة استرداد المبلغ المطلوبة غير متاحة حاليًا.',
    ],

    'return-status' => [
        'pending' => 'قيد الانتظار',
        'approved' => 'تمت الموافقة',
        'rejected' => 'مرفوض',
        'received' => 'تم الاستلام',
        'restocked' => 'أُعيدت المنتجات إلى المخزون',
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
        'ineligible' => 'لا يمكن إرجاع هذا الطلب.',
        'order-missing' => 'الطلب المرتبط بطلب الإرجاع لم يعد موجودًا.',
        'nothing-to-refund' => 'لا توجد منتجات تم فحصها ويمكن رد قيمتها.',
        'shipment-not-allowed' => 'لا يمكن تسجيل شحنة الإرجاع إلا بعد الموافقة على الطلب.',
    ],

    'acl' => [
        'returns' => [
            'returns' => 'طلبات الإرجاع',
            'show' => 'عرض طلبات الإرجاع',
        ],
    ],

    'tenant-acl' => [
        'returns' => [
            'returns' => 'طلبات الإرجاع',
            'show' => 'عرض طلبات الإرجاع',
            'update' => 'تعديل طلبات الإرجاع',
            'approve' => 'الموافقة على طلبات الإرجاع',
            'reject' => 'رفض طلبات الإرجاع',
            'mark-received' => 'تسجيل استلام المنتجات المرتجعة',
            'restock' => 'إعادة المرتجعات للمخزون',
            'refund' => 'استرداد مبالغ المنتجات المرتجعة',
            'policy-manage' => 'إدارة سياسة الإرجاع',
        ],
    ],

    'vendor-acl' => [
        'returns' => [
            'returns' => 'طلبات الإرجاع',
            'show' => 'عرض طلبات الإرجاع',
            'inspect' => 'فحص المرتجعات',
        ],
    ],

];
