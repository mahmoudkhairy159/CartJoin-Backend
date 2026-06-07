<?php

namespace Modules\Vehicle\Database\Seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Modules\Vehicle\App\Models\SpecialOption;

class SpecialOptionSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $specialOptions = [
            [
                'title_en' => 'WiFi',
                'title_ar' => 'واي فاي',
                'description_en' => 'Wireless internet connectivity',
                'description_ar' => 'اتصال إنترنت لاسلكي',
                'slug' => 'wifi',
                'order' => 1,
            ],
            [
                'title_en' => 'Air Conditioning',
                'title_ar' => 'تكييف هواء',
                'description_en' => 'Climate control system',
                'description_ar' => 'نظام التحكم في المناخ',
                'slug' => 'air-conditioning',
                'order' => 2,
            ],
            [
                'title_en' => 'Bluetooth',
                'title_ar' => 'بلوتوث',
                'description_en' => 'Bluetooth connectivity for audio streaming',
                'description_ar' => 'اتصال بلوتوث لبث الصوت',
                'slug' => 'bluetooth',
                'order' => 3,
            ],
            [
                'title_en' => 'USB Ports',
                'title_ar' => 'منافذ USB',
                'description_en' => 'USB charging and data ports',
                'description_ar' => 'منافذ USB للشحن ونقل البيانات',
                'slug' => 'usb-ports',
                'order' => 4,
            ],
            [
                'title_en' => 'GPS Navigation',
                'title_ar' => 'ملاحة GPS',
                'description_en' => 'Built-in GPS navigation system',
                'description_ar' => 'نظام ملاحة GPS مدمج',
                'slug' => 'gps-navigation',
                'order' => 5,
            ],
            [
                'title_en' => 'Leather Seats',
                'title_ar' => 'مقاعد جلدية',
                'description_en' => 'Premium leather upholstery',
                'description_ar' => 'تنجيد جلدي فاخر',
                'slug' => 'leather-seats',
                'order' => 6,
            ],
            [
                'title_en' => 'Sunroof',
                'title_ar' => 'فتحة سقف',
                'description_en' => 'Panoramic or standard sunroof',
                'description_ar' => 'فتحة سقف بانورامية أو قياسية',
                'slug' => 'sunroof',
                'order' => 7,
            ],
            [
                'title_en' => 'Backup Camera',
                'title_ar' => 'كاميرا خلفية',
                'description_en' => 'Rear view camera for parking assistance',
                'description_ar' => 'كاميرا خلفية لمساعدة في ركن السيارة',
                'slug' => 'backup-camera',
                'order' => 8,
            ],
            [
                'title_en' => 'Parking Sensors',
                'title_ar' => 'حساسات ركن',
                'description_en' => 'Front and rear parking sensors',
                'description_ar' => 'حساسات ركن أمامية وخلفية',
                'slug' => 'parking-sensors',
                'order' => 9,
            ],
            [
                'title_en' => 'Cruise Control',
                'title_ar' => 'مثبت سرعة',
                'description_en' => 'Automatic speed control system',
                'description_ar' => 'نظام التحكم التلقائي في السرعة',
                'slug' => 'cruise-control',
                'order' => 10,
            ],
            [
                'title_en' => 'Keyless Entry',
                'title_ar' => 'دخول بدون مفتاح',
                'description_en' => 'Keyless entry and start system',
                'description_ar' => 'نظام الدخول والتشغيل بدون مفتاح',
                'slug' => 'keyless-entry',
                'order' => 11,
            ],
            [
                'title_en' => 'Heated Seats',
                'title_ar' => 'مقاعد مدفأة',
                'description_en' => 'Front and/or rear heated seats',
                'description_ar' => 'مقاعد مدفأة أمامية و/أو خلفية',
                'slug' => 'heated-seats',
                'order' => 12,
            ],
            [
                'title_en' => 'Cooled Seats',
                'title_ar' => 'مقاعد مبردة',
                'description_en' => 'Ventilated and cooled seats',
                'description_ar' => 'مقاعد مبردة وتهوية',
                'slug' => 'cooled-seats',
                'order' => 13,
            ],
            [
                'title_en' => 'Premium Sound System',
                'title_ar' => 'نظام صوت فاخر',
                'description_en' => 'High-quality audio system',
                'description_ar' => 'نظام صوت عالي الجودة',
                'slug' => 'premium-sound-system',
                'order' => 14,
            ],
            [
                'title_en' => 'Wireless Charging',
                'title_ar' => 'شحن لاسلكي',
                'description_en' => 'Wireless phone charging pad',
                'description_ar' => 'لوحة شحن لاسلكي للهاتف',
                'slug' => 'wireless-charging',
                'order' => 15,
            ],
            [
                'title_en' => '360 Camera',
                'title_ar' => 'كاميرا 360',
                'description_en' => '360-degree surround view camera',
                'description_ar' => 'كاميرا رؤية محيطة 360 درجة',
                'slug' => '360-camera',
                'order' => 16,
            ],
            [
                'title_en' => 'Lane Assist',
                'title_ar' => 'مساعدة الحفاظ على المسار',
                'description_en' => 'Lane keeping assist system',
                'description_ar' => 'نظام المساعدة في الحفاظ على المسار',
                'slug' => 'lane-assist',
                'order' => 17,
            ],
            [
                'title_en' => 'Blind Spot Monitor',
                'title_ar' => 'مراقبة النقطة العمياء',
                'description_en' => 'Blind spot detection system',
                'description_ar' => 'نظام كشف النقطة العمياء',
                'slug' => 'blind-spot-monitor',
                'order' => 18,
            ],
            [
                'title_en' => 'Adaptive Cruise Control',
                'title_ar' => 'مثبت سرعة تكيفي',
                'description_en' => 'Advanced adaptive cruise control',
                'description_ar' => 'مثبت سرعة تكيفي متقدم',
                'slug' => 'adaptive-cruise-control',
                'order' => 19,
            ],
            [
                'title_en' => 'Automatic Emergency Braking',
                'title_ar' => 'فرملة طوارئ تلقائية',
                'description_en' => 'Automatic emergency braking system',
                'description_ar' => 'نظام فرملة طوارئ تلقائي',
                'slug' => 'automatic-emergency-braking',
                'order' => 20,
            ],
        ];

        foreach ($specialOptions as $option) {
            SpecialOption::create([
                'status' => 1,
                'order' => $option['order'],
                'created_by' => 1,
                'updated_by' => 1,
                'title:en' => $option['title_en'],
                'title:ar' => $option['title_ar'],
                'description:en' => $option['description_en'],
                'description:ar' => $option['description_ar'],
                'slug:en' => $option['slug'],
                'slug:ar' => $option['slug'],
            ]);
        }

        $this->command->info('Special options seeder completed successfully!');
        $this->command->info('Total special options created: '.count($specialOptions));

        $this->seedStatistics('SpecialOptionSeeder', [
            'Definitions in seeder' => count($specialOptions),
            'Rows in special_options' => SpecialOption::count(),
        ]);
    }
}

