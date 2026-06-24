<?php

declare(strict_types=1);

/**
 * ملف اللغة الاحتياطي القديم.
 *
 * المصدر الموحد والرسمي لجميع رسائل التطبيق المشتركة موجود الآن في
 * Modules/BaseModule/lang/ar/app.php ويُشار إليه عبر نطاق الترجمة
 * `basemodule::app.*`.
 *
 * يُحتفظ بهذا الملف فقط لضمان التوافق مع أي استدعاءات قديمة باستخدام
 * `__('app.*')`. فهو يعيد تصدير تعريفات BaseModule بحيث تبقى هناك نقطة
 * واحدة فقط لصيانة النصوص المشتركة.
 */
return require module_path('BaseModule').'/lang/ar/app.php';
