<?php

declare(strict_types=1);

return [
    'validation-error-message' => 'فشل التحقق من البيانات.',

    'program_not_active' => 'برنامج الولاء غير مفعّل.',
    'program_not_found' => 'لم يتم العثور على برنامج الولاء.',
    'account_not_found' => 'لم يتم العثور على حساب الولاء.',
    'account_suspended' => 'حساب الولاء هذا موقوف.',
    'account_closed' => 'حساب الولاء هذا مغلق.',
    'insufficient_points' => 'نقاط الولاء غير كافية.',
    'below_minimum' => 'النقاط المطلوبة أقل من الحد الأدنى للاستبدال.',
    'invalid_increment' => 'النقاط المطلوبة ليست زيادة استبدال صالحة.',
    'exceeds_cap' => 'الاستبدال يتجاوز الحد الأقصى المسموح للسلة.',
    'wrong_currency' => 'عملة حساب الولاء لا تطابق السلة.',
    'stale_policy' => 'تم تغيير سياسة الولاء؛ حدّث المعاينة وحاول مرة أخرى.',
    'reservation_not_active' => 'الحجز لم يعد نشطًا.',
    'reservation_expired' => 'انتهت صلاحية الحجز؛ أعد بدء الدفع.',
    'duplicate_idempotency' => 'مفتاح الخدمة يتعارض مع طلب سابق.',
    'invalid_state_transition' => 'انتقال حالة الولاء غير صالح.',
    'tier_overlap' => 'يجب أن تكون عتبات المستويات متزايدة بشكل صارم بدون تداخل.',
    'tier_not_deletable' => 'لا يمكن حذف مستوى مشار إليه.',
    'adjustment_self_approval' => 'لا يمكن للمقدّم اعتماد تعديل فوق الحد.',
    'adjustment_below_floor' => 'التعديل سيخالف الحد الأدنى المسموح للرصيد السالب.',
    'adjustment_not_pending' => 'يمكن اعتماد أو رفض التعديلات المعلقة فقط.',
    'export_not_ready' => 'التصدير غير جاهز للتنزيل.',
    'export_expired' => 'انتهت صلاحية التصدير.',
    'feature_unavailable' => 'الولاء غير متاح لهذا المستأجر.',
    'tenant_context_required' => 'يلزم سياق متجر صالح في ترويسة X-Tenant-Id.',

    'labels' => [
        'status' => [
            '1' => 'نشط',
            '2' => 'موقوف',
            '3' => 'مغلق',
        ],
        'program_status' => [
            '1' => 'مسودة',
            '2' => 'مجدول',
            '3' => 'نشط',
            '4' => 'متوقف مؤقتًا',
            '5' => 'قيد الإنهاء',
            '6' => 'غير نشط',
        ],
        'transaction_type' => [
            '1' => 'كسب شراء',
            '2' => 'مكافأة أول طلب',
            '3' => 'مكافأة إحالة',
            '4' => 'مكافأة عيد ميلاد',
            '5' => 'مكافأة تقييم',
            '6' => 'مكافأة حملة',
            '7' => 'إضافة يدوية',
            '8' => 'خصم يدوي',
            '9' => 'خصم استبدال',
            '10' => 'استرجاع استبدال',
            '11' => 'عكس كسب',
            '12' => 'خصم انتهاء صلاحية',
            '13' => 'تعديل مستوى',
            '14' => 'رصيد ترحيل',
            '15' => 'خصم ترحيل',
        ],
    ],

    'notifications' => [
        'expiry_title' => 'ستنتهي صلاحية نقاط الولاء قريبًا',
        'expiry_message' => 'ستنتهي صلاحية بعض نقاط الولاء خلال :days يومًا.',
        'points_earned_subject' => 'لقد كسبت :points نقطة ولاء',
        'points_expiring_subject' => 'تنتهي صلاحية نقاط ولائك قريبًا',
        'tier_changed_subject' => 'مستوى ولائك الآن :tier',
        'points_redeemed_subject' => 'لقد استبدلت :points نقطة ولاء',
    ],

    'acl' => [
        'groups' => [
            'loyalty-program' => 'برنامج الولاء',
            'loyalty-accounts' => 'حسابات الولاء',
            'loyalty-tiers' => 'مستويات الولاء',
            'loyalty-adjustments' => 'تعديلات الولاء',
            'loyalty-reports' => 'تقارير الولاء',
        ],
        'loyalty-program' => [
            'show' => 'عرض برنامج الولاء',
            'manage' => 'إدارة برنامج الولاء',
            'activate' => 'تفعيل إصدارات برنامج الولاء',
        ],
        'loyalty-tiers' => [
            'show' => 'عرض مستويات الولاء',
            'manage' => 'إدارة مستويات الولاء',
        ],
        'loyalty-accounts' => [
            'view' => 'عرض حسابات الولاء',
            'manage_status' => 'تغيير حالة حساب الولاء',
            'adjust' => 'إنشاء تعديلات الولاء',
            'approve_large_adjustment' => 'اعتماد التعديلات الكبيرة',
        ],
        'loyalty-reports' => [
            'view' => 'عرض تقارير الولاء',
            'liability-view' => 'عرض التزامات الولاء',
            'reconcile' => 'تسوية الولاء',
            'export' => 'تصدير تقارير الولاء',
        ],
        'admin' => [
            'programs-show-all' => 'عرض جميع برامج الولاء',
            'risk-monitor' => 'مراقبة مخاطر الولاء',
        ],
    ],
    'reconciliation' => [
        'queued' => 'تمت جدولة تسوية الولاء.',
    ],
];
