<?php

return [

    'acl' => [
        'catalog' => 'الكاتالوج',
        'products' => [
            'show' => 'عرض المنتجات',
            'create' => 'إنشاء منتجات',
            'update' => 'تعديل المنتجات',
            'destroy' => 'حذف المنتجات',
            'publish' => 'نشر / إلغاء نشر المنتجات',
            'export' => 'تصدير المنتجات',
            'import' => 'استيراد المنتجات',
        ],
        'attributes' => [
            'manage' => 'إدارة الخصائص',
        ],
        'vendor_products' => [
            'label' => 'منتجات البائعين',
            'show' => 'عرض منتجات البائعين',
            'create' => 'إنشاء منتجات البائعين',
            'update' => 'تحديث منتجات البائعين',
            'destroy' => 'حذف منتجات البائعين',
            'submit' => 'إرسال منتجات البائعين للمراجعة',
        ],
    ],

    'products' => [
        'active-limit-reached' => 'بلغ هذا البائع الحد الأقصى وهو :limit منتجاً نشطاً في هذا المتجر.',
        'created-successfully' => 'تم إنشاء المنتج بنجاح.',
        'updated-successfully' => 'تم تحديث المنتج بنجاح.',
        'deleted-successfully' => 'تم حذف المنتج بنجاح.',
        'not-found' => 'المنتج غير موجود.',
        'published-successfully' => 'تم نشر المنتج بنجاح.',
        'unpublished-successfully' => 'تم إلغاء نشر المنتج بنجاح.',
        'submitted-for-review' => 'تم إرسال المنتج للمراجعة.',
        'variants-generated' => 'تم إنشاء المتغيرات بنجاح.',
        'variant-deleted' => 'تم حذف المتغير بنجاح.',
        'image-uploaded' => 'تم رفع الصورة بنجاح.',
        'images-reordered' => 'تم إعادة ترتيب الصور بنجاح.',
        'image-deleted' => 'تم حذف الصورة بنجاح.',
        'image-not-found' => 'الصورة غير موجودة.',
        'sku-already-taken' => 'رمز SKU هذا مستخدم بالفعل لمنتج آخر في هذا المتجر.',

        'type' => [
            'simple' => 'بسيط',
            'variable' => 'متغير',
        ],
        'status' => [
            'draft' => 'مسودة',
            'active' => 'نشط',
            'inactive' => 'غير نشط',
            'archived' => 'مؤرشف',
            'under_review' => 'قيد المراجعة',
        ],
        'weight_unit' => [
            'g' => 'جرام',
            'kg' => 'كيلوجرام',
            'lb' => 'رطل',
        ],

        'export' => [
            'no_products_found' => 'لا توجد منتجات للتصدير.',
            'failed_to_start' => 'فشل بدء التصدير.',
        ],
        'import' => [
            'dispatched' => 'بدأت عملية استيراد المنتجات؛ سيتم إشعارك عند الانتهاء.',
        ],
    ],

    'attributes' => [
        'created-successfully' => 'تم إنشاء الخاصية بنجاح.',
        'updated-successfully' => 'تم تحديث الخاصية بنجاح.',
        'deleted-successfully' => 'تم حذف الخاصية بنجاح.',
        'not-found' => 'الخاصية غير موجودة.',
        'type' => [
            'select' => 'قائمة منسدلة',
            'text' => 'نص',
            'color' => 'لون',
            'boolean' => 'صحيح/خطأ',
        ],
    ],

    'attribute-groups' => [
        'created-successfully' => 'تم إنشاء مجموعة الخصائص بنجاح.',
        'updated-successfully' => 'تم تحديث مجموعة الخصائص بنجاح.',
        'deleted-successfully' => 'تم حذف مجموعة الخصائص بنجاح.',
        'not-found' => 'مجموعة الخصائص غير موجودة.',
    ],

    'attribute-values' => [
        'created-successfully' => 'تم إنشاء قيمة الخاصية بنجاح.',
        'updated-successfully' => 'تم تحديث قيمة الخاصية بنجاح.',
        'deleted-successfully' => 'تم حذف قيمة الخاصية بنجاح.',
        'not-found' => 'قيمة الخاصية غير موجودة.',
    ],

    'export' => [
        'id' => 'المعرف',
        'tenant_id' => 'معرف المتجر',
        'vendor_id' => 'معرف البائع',
        'brand_id' => 'معرف العلامة',
        'type' => 'النوع',
        'status' => 'الحالة',
        'sku' => 'رمز SKU',
        'slug' => 'المعرّف النصي',
        'name' => 'الاسم',
        'published_at' => 'تاريخ النشر',
        'created_at' => 'تاريخ الإنشاء',
    ],

];
