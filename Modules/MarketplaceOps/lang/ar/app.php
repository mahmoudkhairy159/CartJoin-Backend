<?php

declare(strict_types=1);

return [
    'acl' => ['group' => 'عمليات السوق', 'show' => 'عرض عمليات السوق', 'publish' => 'نشر سياسات خدمة المتجر', 'accept' => 'قبول سياسات مساحة العمل', 'create' => 'فتح حالات خدمة البائع', 'review' => 'مراجعة حالات الخدمة وإسنادها', 'respond' => 'الرد على حالات الخدمة والاعتراض على التنبيهات'],
    'errors' => [
        'not_found' => 'هذا السجل غير متاح في مساحة عملك.',
        'invalid_kind' => 'اختر فئة مدعومة للحالة.',
        'policy_changed' => 'نُشرت سياسة أحدث. اقرأ النسخة الحالية قبل قبولها.',
        'reviewer_required' => 'يلزم مراجع نشط من فريق المتجر لديه صلاحية مراجعة الحالات.',
        'invalid_intent' => 'اختر الرد أو الاعتراض.',
        'appeal_unavailable' => 'لا يوجد تنبيه متاح للاعتراض عليه في هذه الحالة.',
        'case_closed' => 'هذه الحالة مغلقة. حدّث الصفحة لمراجعة حالتها الحالية.',
        'invalid_outcome' => 'اختر توجيه تنبيه أو حل الحالة أو رفضها.',
        'no_change' => 'غيّر المراجع أو موعد الاستحقاق قبل الحفظ.',
        'revision_conflict' => 'تغيّرت هذه الحالة. حدّث الصفحة واقرأ آخر رد قبل الحفظ.',
        'general_source' => 'الحالات العامة لا تتطلب سجلاً مرجعياً.',
        'source_required' => 'اختر السجل المرتبط بالحالة.',
        'not_cancelled' => 'الطلب المختار لم يتم إلغاؤه.',
        'target_required' => 'لا يوجد لهذا الطلب موعد إرسال متأخر مسجّل ومؤهل للمراجعة.',
        'invalid_clock' => 'أدخل مدة إرسال من ساعة إلى ٨٧٦٠ ساعة أو اترك المؤقت معطّلاً.',
        'invalid_document_types' => 'اختر أنواع مستندات صحيحة دون تكرار.',
        'expiry_subset' => 'يمكن اشتراط تاريخ الانتهاء لأنواع المستندات المطلوبة فقط.',
        'scope_forbidden' => 'حسابك لا يملك صلاحية تنفيذ هذه العملية.',
        'request_key' => 'يلزم معرّف طلب صحيح.',
        'invalid_text' => 'أدخل نصاً ضمن الطول المسموح.',
        'invalid_date' => 'أدخل تاريخاً ووقتاً صحيحين.',
        'idempotency_conflict' => 'استُخدم معرّف هذا الطلب من قبل مع محتوى مختلف.',
    ],
    'enums' => [
        'ServiceCaseResponseIntent' => ['reply' => 'رد', 'appeal' => 'اعتراض على تنبيه'],
        'ServiceCaseStatus' => ['open' => 'مفتوحة', 'response_received' => 'تم استلام الرد', 'warning' => 'تنبيه', 'resolved' => 'تم الحل', 'dismissed' => 'مرفوضة'],
        'ServiceCaseKind' => ['late_dispatch' => 'تأخر الإرسال', 'cancellation' => 'إلغاء', 'document' => 'مستند', 'general' => 'عامة'],
        'ServiceCaseEventKind' => ['opened' => 'فتح الحالة', 'response' => 'رد', 'appeal' => 'اعتراض', 'review' => 'مراجعة', 'assignment' => 'إسناد'],
        'OperationsActorType' => ['platform' => 'فريق المنصة', 'tenant' => 'فريق المتجر', 'vendor' => 'فريق البائع', 'system' => 'النظام', 'customer' => 'العميل', 'unknown' => 'جهة غير مسجلة'],
        'ServiceTargetReason' => ['monitored' => 'قيد المتابعة', 'no_policy' => 'لم توجد سياسة عند التأكيد', 'no_acceptance' => 'لم توجد سياسة مقبولة عند التأكيد', 'clock_disabled' => 'مؤقت الإرسال معطّل', 'no_confirmation_evidence' => 'وقت التأكيد غير متاح'],
        'DispatchEvidence' => ['awaiting' => 'بانتظار إرسال الطلب كاملاً', 'recorded' => 'وقت الإرسال مسجّل', 'time_unknown' => 'وقت الإرسال غير متاح'],
    ],
];
