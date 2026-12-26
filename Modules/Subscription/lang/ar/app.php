<?php

declare(strict_types=1);

return [
    'application-offer-required' => 'راجع العرض المقترح ووافق عليه قبل إعادة الإرسال.',
    'document-permission' => 'مراجعة مستندات طلب التاجر الخاصة',
    'document-policy-unavailable' => 'سياسة المستندات غير متاحة.',
    'document-review-required' => 'تحقق من المستندات المطلوبة قبل الموافقة.',
    'document-upload-required' => 'ارفع جميع المستندات المطلوبة قبل إعادة الإرسال.',
    'application-resubmitted' => 'أعاد مقدم الطلب إرساله بعد التحقق من الهاتف.',
    'finance-recovery' => 'مراجعة مدفوعات الاشتراك الفعلية',
    'duplicate-application' => 'يوجد طلب مفعّل يطابق هذا النشاط. راجعه قبل الموافقة على متجر ثانٍ.',
    'duplicate-override' => 'مراجعة التكرار:',
    'application-review-changed' => 'تغير الطلب أو تم تعيينه لمراجع آخر. حدّث الصفحة قبل المتابعة.','notice-title' => 'اشتراكك في CartJoin', 'notices' => ['trial_ending_7' => 'تنتهي فترتك التجريبية بعد سبعة أيام. راجع الباقة قبل تقييد المبيعات الجديدة.', 'trial_ending_1' => 'تنتهي فترتك التجريبية غدًا. راجع الباقة والفوترة.', 'enrolled' => 'بدأت الفترة التجريبية لباقتك.', 'change_confirmed' => 'تم تأكيد تغيير الباقة. راجع تاريخ بدء الباقة الجديدة في صفحة الاشتراك.', 'test_payment_declined' => 'رُفض دفع اشتراك تجريبي. لم يتم خصم أموال حقيقية.', 'test_payment_paid' => 'سُجل دفع اشتراك تجريبي. لم يتم خصم أموال حقيقية.', 'paid_unprovisioned' => 'تم تسجيل الدفع، لكن تفعيل الباقة يحتاج إلى مراجعة مالية.', 'paid_invoice_reconciled' => 'تمت مطابقة الدفعة وتفعيل الباقة.', 'cancellation_scheduled' => 'سينتهي اشتراكك بعد فترة الخدمة الحالية.', 'cancellation_revoked' => 'تم التراجع عن الإلغاء المجدول.', 'cancelled' => 'انتهت فترة اشتراكك. ما زال بإمكانك تجهيز الطلبات الحالية ومتابعة الإرجاع واسترداد المبالغ.', 'sales_restricted' => 'المبيعات الجديدة مقيدة حتى تسوية مشكلة الفوترة.', 'renewal_due' => 'فاتورة اشتراك المنصة مستحقة. راجعها قبل انتهاء المهلة.', 'scheduled_change_blocked' => 'يحتاج تغيير الباقة المجدول إلى مراجعة لتغير الاستخدام أو الالتزامات.', 'merchant_provisioned' => 'تم تجهيز متجرك. تأكد من أن صاحب المتجر يستطيع تسجيل الدخول، ثم أكمل الإعداد.'], 'SubscriptionStatus' => ['trialing' => 'تجريبي', 'active' => 'نشط', 'past_due' => 'فات موعد الدفع', 'suspended' => 'المبيعات الجديدة مقيدة', 'cancelled' => 'ملغى', 'expired' => 'منتهي'], 'BillingInvoiceStatus' => ['pending' => 'بانتظار الدفع', 'paid' => 'مدفوع', 'void' => 'ملغى ماليًا', 'failed' => 'فشل الدفع'], 'BillingCycle' => ['monthly' => 'شهري', 'annual' => 'سنوي'], 'ApplicationStatus' => [
        'changes_requested' => 'التغييرات مطلوبة','submitted' => 'مقدم', 'under_review' => 'قيد المراجعة', 'approved' => 'معتمد', 'rejected' => 'مرفوض', 'provisioned' => 'تم تجهيز المتجر', 'closed' => 'المتجر مغلق'], 'title' => 'الاشتراك والتفعيل', 'success' => 'تم الحفظ بنجاح', 'checkout-unavailable' => 'لا يمكن تقديم طلبات جديدة في هذا المتجر مؤقتًا. ما زال بإمكانك متابعة طلباتك السابقة.',
    'sales-restricted' => 'يجب حل مشكلة الفوترة قبل بدء مبيعات جديدة', 'quota-exceeded' => 'تم تجاوز حد :resource البالغ :limit', 'application-received' => 'تم استلام الطلب للمراجعة', 'conflict' => 'تغيّرت البيانات أثناء التعديل. حدّث الصفحة وحاول مرة أخرى.', 'permissions' => ['subscriptions' => ['show' => 'الاشتراك والتفعيل', 'manage' => 'الاشتراك والتفعيل'], 'merchant-applications' => ['show' => 'الاشتراك والتفعيل', 'manage' => 'الاشتراك والتفعيل']]];
