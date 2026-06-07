<?php

declare(strict_types=1);

namespace Modules\Core\Database\Seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Modules\Core\App\Models\CoreConfig;

class CoreConfigSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $configs = config('core_config');
        $defaultValues = $this->getDefaultValues();

        foreach ($configs as $key => $config) {
            $value = $defaultValues[$key] ?? $config['value'];

            CoreConfig::updateOrCreate(
                ['key' => $key],
                [
                    'key' => $key,
                    'type' => $config['type'],
                    'value' => (string) $value,
                    'display_name' => $config['display_name'],
                    'section' => $config['section'],
                ]
            );
        }

        $this->seedStatistics('CoreConfigSeeder', [
            'Config keys processed' => count($configs),
            'Rows in core_configs' => CoreConfig::count(),
        ]);
    }

    /**
     * Get default values for core configuration.
     *
     * @return array<string, mixed>
     */
    private function getDefaultValues(): array
    {
        return [
            'title_en' => 'Al Ouf Platform',
            'title_ar' => 'منصة العوف',
            'slogan_en' => 'Your Trusted Delivery Partner',
            'slogan_ar' => 'شريك التوصيل الموثوق',
            'summary_en' => 'Fast and reliable delivery services across the region',
            'summary_ar' => 'خدمات توصيل سريعة وموثوقة في جميع أنحاء المنطقة',
            'auth_driver_phone_login_enabled' => '1',
            'auth_driver_dual_login_enabled' => '1',
            'auth_driver_sms_otp_enabled' => '1',
            'auth_driver_otp_ttl_minutes' => '5',
            'auth_driver_otp_max_attempts' => '5',
            'auth_driver_otp_resend_cooldown_seconds' => '60',
            'auth_user_phone_login_enabled' => '1',
            'auth_user_dual_login_enabled' => '1',
            'auth_user_sms_otp_enabled' => '1',
            'auth_user_otp_ttl_minutes' => '5',
            'auth_user_otp_max_attempts' => '5',
            'auth_user_otp_resend_cooldown_seconds' => '60',
            'maintenance_mode' => '0',
            'contact_email' => 'info@alouf.com',
            'contact_phone_number' => '+966501234567',
            'support_phone_number' => '+966501234567',
            'contact_whatsapp_phone_number' => '+966501234567',
            'map_latitude' => '24.7136',
            'map_longitude' => '46.6753',
            'facebook_link' => 'https://facebook.com/alouf',
            'instagram_link' => 'https://instagram.com/alouf',
            'twitter_link' => 'https://twitter.com/alouf',
            'linkedin_link' => 'https://linkedin.com/company/alouf',
            'tiktok_link' => 'https://tiktok.com/@alouf',
            'google_maps_api_key' => 'AIzaSyBvOkBwv90yDlDg2aXcFdEfGhIjKlMnOpQr',
            'google_recaptcha_api_key' => '6LcBvOkBwv90yDlDg2aXcFdEfGhIjKlMnOpQr',
            'google_analytics_clint_id' => 'GA-123456789-1',
            'mobile_app_client_google_store_link' => 'https://play.google.com/store/apps/details?id=com.alouf.client',
            'mobile_app_client_apple_store_link' => 'https://apps.apple.com/app/alouf-client/id123456789',
            'mobile_app_client_android_version' => '1.2.3',
            'mobile_app_client_android_minimum_version' => '1.2.3',
            'mobile_app_client_ios_version' => '1.2.3',
            'mobile_app_client_ios_minimum_version' => '1.2.3',
            'mobile_app_client_guest_mode' => '1',
            'mobile_app_client_test_mode' => '0',
            'mobile_app_driver_google_store_link' => 'https://play.google.com/store/apps/details?id=com.alouf.driver',
            'mobile_app_driver_apple_store_link' => 'https://apps.apple.com/app/alouf-driver/id987654321',
            'mobile_app_driver_android_version' => '2.1.0',
            'mobile_app_driver_android_minimum_version' => '2.1.0',
            'mobile_app_driver_ios_version' => '2.1.0',
            'mobile_app_driver_ios_minimum_version' => '2.1.0',
            'mobile_app_driver_guest_mode' => '0',
            'mobile_app_driver_test_mode' => '1',
            'max_speed_kph' => '80',
            'max_radius_meters' => '100',
            'reservation_window_days' => '7',
            'default_theme' => 'light',
            'cancellation_policy_en' => "
<div style='font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6'>
<h2>Enterprise Cancellation Policy – Egypt</h2>
<p>All transportation services provided by AlOuf Fleet & Transportation Management are strictly governed by written contractual agreements.</p>

<h3>1. Binding Schedules</h3>
<p>All confirmed trips and routes are financially binding once scheduled.</p>

<h3>2. Notice Period</h3>
<ul>
<li>Minimum 24-hour written notice for single trip cancellations.</li>
<li>30–60 days written notice for contract termination unless otherwise agreed.</li>
</ul>

<h3>3. Charges</h3>
<p>Failure to comply with notice periods may result in full service charges and recovery of operational losses.</p>

<h3>4. Force Majeure</h3>
<p>No liability shall arise from cancellations caused by governmental orders, security restrictions, road closures, fuel shortages, civil unrest, or events beyond reasonable control.</p>
</div>
",

            'cancellation_policy_ar' => "
<div style='font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.8;direction:rtl;text-align:right'>
<h2>سياسة الإلغاء المؤسسية – مصر</h2>
<p>تخضع جميع الخدمات لعقود مكتوبة ملزمة.</p>

<h3>1. الجداول الملزمة</h3>
<p>تعتبر جميع الرحلات المؤكدة ملزمة مالياً.</p>

<h3>2. مدة الإشعار</h3>
<ul>
<li>إشعار كتابي قبل 24 ساعة للرحلات الفردية.</li>
<li>إشعار 30 إلى 60 يوماً لإنهاء التعاقد.</li>
</ul>

<h3>3. الرسوم</h3>
<p>يحق للشركة تحصيل كامل الرسوم في حال عدم الالتزام.</p>
</div>
",

            'cancellation_policy_client_en' => "
<div style='font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6'>
<h2>Client Cancellation – Enterprise Protection</h2>
<p>The Client bears financial responsibility for confirmed schedules.</p>
<ul>
<li>Late cancellations may result in full invoice liability.</li>
<li>Repeated cancellations constitute material breach.</li>
<li>Outstanding dues must be cleared prior to termination.</li>
</ul>
<p>The Company reserves the right to suspend services for non-payment without liability.</p>
</div>
",

            'cancellation_policy_client_ar' => "
<div style='font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.8;direction:rtl;text-align:right'>
<h2>إلغاء العميل – حماية مؤسسية</h2>
<p>يتحمل العميل المسؤولية المالية عن الجداول المؤكدة.</p>
<ul>
<li>يحق للشركة احتساب كامل الفاتورة عند الإلغاء المتأخر.</li>
<li>تكرار الإلغاء يعد إخلالاً جوهرياً بالعقد.</li>
</ul>
</div>
",

            'cancellation_policy_driver_en' => "
<div style='font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6'>
<h2>Driver Cancellation Policy – Egypt</h2>
<p>Drivers must execute assigned routes unless prevented by documented emergency.</p>
<ul>
<li>Immediate notification to Operations is mandatory.</li>
<li>Unauthorized absence may result in disciplinary action under Egyptian Labor Law No. 12/2003.</li>
</ul>
</div>
",

            'cancellation_policy_driver_ar' => "
<div style='font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.8;direction:rtl;text-align:right'>
<h2>سياسة إلغاء السائق – مصر</h2>
<p>يلتزم السائق بتنفيذ الرحلات المسندة إليه.</p>
<ul>
<li>الإخطار الفوري إلزامي.</li>
<li>الغياب غير المبرر يعرض لإجراءات تأديبية.</li>
</ul>
</div>
",

            'terms_of_services_en' => "
<div style='font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6'>
<h2>Enterprise Terms of Service – Egypt</h2>

<h3>1. Independent Contractor</h3>
<p>The Company operates solely as an independent contractor.</p>

<h3>2. Limitation of Liability</h3>
<ul>
<li>No liability for indirect or consequential damages.</li>
<li>Total liability capped at one month service fee.</li>
</ul>

<h3>3. Indemnification</h3>
<p>The Client indemnifies the Company against claims arising from passenger misconduct or inaccurate data.</p>

<h3>4. Insurance</h3>
<p>Vehicles insured under Egyptian mandatory motor insurance laws.</p>

<h3>5. Governing Law</h3>
<p>Governed exclusively by Egyptian law.</p>
</div>
",

            'terms_of_services_ar' => "
<div style='font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.8;direction:rtl;text-align:right'>
<h2>شروط الخدمة المؤسسية – مصر</h2>

<h3>1. صفة المتعهد المستقل</h3>
<p>تعمل الشركة كمتعهد مستقل.</p>

<h3>2. تحديد المسؤولية</h3>
<ul>
<li>لا تتحمل الشركة أضراراً غير مباشرة.</li>
<li>الحد الأقصى للمسؤولية يعادل قيمة شهر واحد.</li>
</ul>

<h3>3. التعويض</h3>
<p>يلتزم العميل بتعويض الشركة عن أي مطالبات ناتجة عن بيانات غير صحيحة.</p>
</div>
",

            'terms_of_services_client_en' => "
<div style='font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6'>
<h2>Client Terms – Enterprise Level</h2>
<ul>
<li>Provide accurate manifests and pickup locations.</li>
<li>Ensure passenger discipline and supervision.</li>
<li>Settle invoices within contractual terms.</li>
<li>Indemnify Company for third-party claims arising from client negligence.</li>
</ul>
</div>
",

            'terms_of_services_client_ar' => "
<div style='font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.8;direction:rtl;text-align:right'>
<h2>شروط العميل – مستوى مؤسسي</h2>
<ul>
<li>تقديم بيانات دقيقة.</li>
<li>ضمان التزام الركاب.</li>
<li>سداد المستحقات في مواعيدها.</li>
<li>تعويض الشركة عن أي مطالبات بسبب إهمال العميل.</li>
</ul>
</div>
",

            'terms_of_services_driver_en' => "
<div style='font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6'>
<h2>Driver Terms – Enterprise Compliance</h2>
<ul>
<li>Strict compliance with Egyptian Traffic Law No. 66/1973.</li>
<li>Maintain vehicle inspection logs.</li>
<li>Protect passenger data confidentiality.</li>
<li>Submit to operational GPS monitoring.</li>
</ul>
</div>
",

            'terms_of_services_driver_ar' => "
<div style='font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.8;direction:rtl;text-align:right'>
<h2>شروط السائق – امتثال مؤسسي</h2>
<ul>
<li>الالتزام بقانون المرور المصري.</li>
<li>الفحص اليومي للمركبة.</li>
<li>حماية سرية البيانات.</li>
<li>الموافقة على أنظمة التتبع.</li>
</ul>
</div>
",

            'privacy_policy_en' => "
<div style='font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6'>
<h2>Enterprise Privacy Policy – Egypt</h2>
<p>Data processed in accordance with Law No.151/2020.</p>
<ul>
<li>GPS tracking enabled for operational safety.</li>
<li>Data retained only as legally required.</li>
<li>No unauthorized third-party disclosure.</li>
<li>Cyber liability limited to reasonable safeguards.</li>
</ul>
</div>
",

            'privacy_policy_ar' => "
<div style='font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.8;direction:rtl;text-align:right'>
<h2>سياسة الخصوصية المؤسسية – مصر</h2>
<ul>
<li>معالجة البيانات وفق قانون 151 لسنة 2020.</li>
<li>استخدام التتبع لضمان السلامة.</li>
<li>عدم مشاركة البيانات دون سند قانوني.</li>
</ul>
</div>
",

            'privacy_policy_client_en' => "
<div style='font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6'>
<h2>Client Data Protection</h2>
<p>Client corporate data is confidential and processed solely for contractual execution. Liability for inaccurate submissions rests with the Client.</p>
</div>
",

            'privacy_policy_client_ar' => "
<div style='font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.8;direction:rtl;text-align:right'>
<h2>حماية بيانات العميل</h2>
<p>تتم معالجة بيانات العميل بسرية تامة ولأغراض التعاقد فقط، ويتحمل العميل مسؤولية دقة البيانات.</p>
</div>
",

            'privacy_policy_driver_en' => "
<div style='font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6'>
<h2>Driver Data Protection</h2>
<p>Driver data processed for employment, payroll, compliance, and safety monitoring. Monitoring systems including GPS may be used.</p>
</div>
",

            'privacy_policy_driver_ar' => "
<div style='font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.8;direction:rtl;text-align:right'>
<h2>حماية بيانات السائق</h2>
<p>تتم معالجة بيانات السائق لأغراض التوظيف والالتزام القانوني ويجوز استخدام أنظمة التتبع.</p>
</div>
",
            'auto_delete_notifications' => 0,
            'auto_delete_notifications_days' => '90',
        ];
    }
}
