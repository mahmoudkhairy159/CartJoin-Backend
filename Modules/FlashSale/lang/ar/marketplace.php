<?php

declare(strict_types=1);

return [
    'approve_proposals' => 'الموافقة على مقترحات العروض لفترة محدودة',
    'propose' => 'اقتراح العروض لفترة محدودة وسحبها',
    'invalid_markdown' => 'يجب أن يكون سعر العرض أقل من السعر العادي وضمن الحد الأقصى للتخفيض.',
    'stale_revision' => 'تغيّر العرض المقترح. أعد تحميله لمراجعة الشروط الحالية.',
    'reminder_closed' => 'يمكن تفعيل التذكير قبل بدء الحملة.',
    'status' => ['pending' => 'قيد المراجعة', 'approved' => 'مقبول', 'rejected' => 'مرفوض', 'withdrawn' => 'مسحوب', 'superseded' => 'تم استبداله'],
    'notices' => [
        'live' => ['title' => 'بدأ عرضك لفترة محدودة', 'message' => 'بدأ عرض :campaign.'],
        'started' => ['title' => 'بدأ العرض لفترة محدودة', 'message' => 'حملة :campaign نشطة الآن.'],
        'ended' => ['title' => 'انتهى العرض لفترة محدودة', 'message' => 'حملة :campaign لم تعد تستقبل عروضًا جديدة.'],
        'exhausted' => ['title' => 'تم حجز الكمية المخصصة', 'message' => 'جميع الوحدات المخصصة في حملة :campaign محجوزة حاليًا.'],
    ],
];
