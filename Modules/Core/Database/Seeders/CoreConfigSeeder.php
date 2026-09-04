<?php

declare(strict_types=1);

namespace Modules\Core\Database\Seeders;

use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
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

        // Prune rows whose key is no longer registered in the config registry.
        // Keeps the table in lockstep with config/core_config.php after keys
        // are removed (e.g. the retired credentials/test-mode keys).
        $registeredKeys = array_keys($configs);
        CoreConfig::whereNotIn('key', $registeredKeys)->delete();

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
            'title_en' => 'Multitenancy E-Commerce Platform',
            'title_ar' => 'منصة تجارة إلكترونية متعددة المستأجرين',
            'slogan_en' => 'Single-database commerce infrastructure for tenant storefronts',
            'slogan_ar' => 'بنية تجارة إلكترونية بقاعدة بيانات واحدة للمتاجر متعددة المستأجرين',
            'summary_en' => 'Reusable Laravel foundation for tenants, users, notifications, reports, files, and shared administration.',
            'summary_ar' => 'أساس لارافيل قابل لإعادة الاستخدام للمستأجرين والمستخدمين والإشعارات والتقارير والملفات والإدارة المشتركة.',
            'auth_user_phone_login_enabled' => '1',
            'auth_user_dual_login_enabled' => '1',
            'auth_user_sms_otp_enabled' => '1',
            'auth_user_otp_ttl_minutes' => '5',
            'auth_user_otp_max_attempts' => '5',
            'auth_user_otp_resend_cooldown_seconds' => '60',
            'maintenance_mode' => '0',
            'contact_email' => 'support@example-commerce.test',
            'contact_phone_number' => '+10000000000',
            'support_phone_number' => '+10000000000',
            'contact_whatsapp_phone_number' => '+10000000000',
            'map_latitude' => '30.0444',
            'map_longitude' => '31.2357',
            'facebook_link' => 'https://facebook.com/example-commerce',
            'instagram_link' => 'https://instagram.com/example-commerce',
            'twitter_link' => 'https://twitter.com/example-commerce',
            'linkedin_link' => 'https://linkedin.com/company/example-commerce',
            'tiktok_link' => 'https://tiktok.com/@example-commerce',
            'mobile_app_client_google_store_link' => '',
            'mobile_app_client_apple_store_link' => '',
            'mobile_app_client_android_version' => '1.0.0',
            'mobile_app_client_android_minimum_version' => '1.0.0',
            'mobile_app_client_ios_version' => '1.0.0',
            'mobile_app_client_ios_minimum_version' => '1.0.0',
            'mobile_app_client_guest_mode' => '1',
            'default_theme' => 'light',
            'cancellation_policy_en' => $this->html('Cancellation Policy', [
                'Orders may be cancelled before fulfillment begins.',
                'Refund eligibility depends on the tenant storefront policy and payment provider status.',
                'Digital, customized, or already fulfilled items may have restricted cancellation rules.',
            ]),
            'cancellation_policy_ar' => $this->htmlAr('سياسة الإلغاء', [
                'يمكن إلغاء الطلبات قبل بدء تنفيذها.',
                'تعتمد أهلية الاسترداد على سياسة متجر المستأجر وحالة مزود الدفع.',
                'قد تخضع المنتجات الرقمية أو المخصصة أو المنفذة بالفعل لقيود إضافية.',
            ]),
            'cancellation_policy_client_en' => $this->html('Customer Cancellation Policy', [
                'Customers can request cancellation from their account when the order is still eligible.',
                'Approved refunds are returned through the original payment method when supported.',
            ]),
            'cancellation_policy_client_ar' => $this->htmlAr('سياسة إلغاء العميل', [
                'يمكن للعملاء طلب الإلغاء من حساباتهم عندما يكون الطلب مؤهلاً.',
                'تتم إعادة المبالغ المقبولة عبر وسيلة الدفع الأصلية عند توفرها.',
            ]),
            'terms_of_services_en' => $this->html('Platform Terms of Service', [
                'Tenants are responsible for storefront content, catalog accuracy, pricing, taxes, and fulfillment rules.',
                'The platform provides shared infrastructure for identity, tenant isolation, notifications, reports, and administration.',
                'Payment, shipping, inventory, and catalog modules should define their own operational rules as they are implemented.',
            ]),
            'terms_of_services_ar' => $this->htmlAr('شروط خدمة المنصة', [
                'يتحمل المستأجرون مسؤولية محتوى المتجر ودقة الكتالوج والأسعار والضرائب وقواعد التنفيذ.',
                'توفر المنصة بنية مشتركة للهوية وعزل المستأجرين والإشعارات والتقارير والإدارة.',
                'يجب أن تحدد وحدات الدفع والشحن والمخزون والكتالوج قواعدها التشغيلية عند تنفيذها.',
            ]),
            'terms_of_services_client_en' => $this->html('Customer Terms of Service', [
                'Customers must provide accurate account, address, and payment information.',
                'Orders are subject to tenant storefront availability, pricing, and fulfillment policies.',
            ]),
            'terms_of_services_client_ar' => $this->htmlAr('شروط خدمة العميل', [
                'يجب على العملاء تقديم بيانات حساب وعنوان ودفع صحيحة.',
                'تخضع الطلبات لتوفر المنتجات والأسعار وسياسات تنفيذ متجر المستأجر.',
            ]),
            'privacy_policy_en' => $this->html('Privacy Policy', [
                'Account, tenant, notification, and support data are processed to operate the platform.',
                'Payment-sensitive data should be delegated to PCI-compliant payment providers.',
                'Tenant-scoped data must remain isolated by tenant_id in the single database.',
            ]),
            'privacy_policy_ar' => $this->htmlAr('سياسة الخصوصية', [
                'تتم معالجة بيانات الحسابات والمستأجرين والإشعارات والدعم لتشغيل المنصة.',
                'ينبغي تفويض بيانات الدفع الحساسة إلى مزودي دفع متوافقين مع معايير PCI.',
                'يجب عزل بيانات كل مستأجر باستخدام tenant_id داخل قاعدة البيانات الواحدة.',
            ]),
            'privacy_policy_client_en' => $this->html('Customer Privacy Policy', [
                'Customer profile, contact, address, and support data are used for account and commerce workflows.',
                'Notification preferences are used to deliver account and order-related updates.',
            ]),
            'privacy_policy_client_ar' => $this->htmlAr('سياسة خصوصية العميل', [
                'تستخدم بيانات الملف الشخصي والتواصل والعنوان والدعم لتشغيل الحساب وسير عمل التجارة.',
                'تستخدم تفضيلات الإشعارات لإرسال تحديثات الحساب والطلبات.',
            ]),
            'auto_delete_notifications' => 0,
            'auto_delete_notifications_days' => '90',
        ];
    }

    /**
     * @param  array<int, string>  $items
     */
    private function html(string $title, array $items): string
    {
        $list = collect($items)->map(fn (string $item) => "<li>{$item}</li>")->implode('');

        return "<div style='font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6'><h2>{$title}</h2><ul>{$list}</ul></div>";
    }

    /**
     * @param  array<int, string>  $items
     */
    private function htmlAr(string $title, array $items): string
    {
        $list = collect($items)->map(fn (string $item) => "<li>{$item}</li>")->implode('');

        return "<div style='font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.8;direction:rtl;text-align:right'><h2>{$title}</h2><ul>{$list}</ul></div>";
    }
}
