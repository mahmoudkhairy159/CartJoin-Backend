<?php

declare(strict_types=1);

namespace Modules\Product\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Product\App\Enums\AttributeType;
use Modules\Product\App\Models\Attribute;
use Modules\Product\App\Models\AttributeGroup;
use Modules\Product\App\Models\AttributeValue;
use Modules\Tenant\App\Models\Tenant;

/** Tenant-local, bilingual starter vocabulary. Reruns keep existing IDs and custom rows. */
class AttributeCatalogSeeder extends Seeder
{
    use ReportsSeederStatistics;

    public function run(): void
    {
        $tenants = Tenant::query()->get(['id']);
        $groupsCreated = $attributesCreated = $valuesCreated = 0;

        foreach ($tenants as $tenant) {
            foreach ($this->catalog() as $groupOrder => $definition) {
                [$groupEn, $groupAr, $attributes] = $definition;
                $group = AttributeGroup::withoutGlobalScopes()
                    ->where('tenant_id', $tenant->id)
                    ->whereHas('translations', fn ($query) => $query->where('locale', 'en')->where('name', $groupEn))
                    ->first();
                if ($group === null) {
                    $group = new AttributeGroup;
                    $group->tenant_id = $tenant->id;
                    $group->sort_order = $groupOrder + 1;
                    $group->translateOrNew('en')->name = $groupEn;
                    $group->translateOrNew('ar')->name = $groupAr;
                    $group->save();
                    $groupsCreated++;
                }

                foreach ($attributes as $attributeOrder => [$nameEn, $nameAr, $type, $values]) {
                    $attribute = Attribute::withoutGlobalScopes()
                        ->where('tenant_id', $tenant->id)
                        ->whereHas('translations', fn ($query) => $query->where('locale', 'en')->where('name', $nameEn))
                        ->first();
                    if ($attribute === null) {
                        $attribute = new Attribute;
                        $attribute->tenant_id = $tenant->id;
                        $attribute->attribute_group_id = $group->id;
                        $attribute->type = $type;
                        $attribute->is_filterable = true;
                        $attribute->is_required = false;
                        $attribute->sort_order = $attributeOrder + 1;
                        $attribute->translateOrNew('en')->name = $nameEn;
                        $attribute->translateOrNew('ar')->name = $nameAr;
                        $attribute->save();
                        $attributesCreated++;
                    }

                    foreach ($values as $valueOrder => $valueDefinition) {
                        [$labelEn, $labelAr] = $valueDefinition;
                        $value = AttributeValue::query()
                            ->where('attribute_id', $attribute->id)
                            ->whereHas('translations', fn ($query) => $query->where('locale', 'en')->where('value', $labelEn))
                            ->first();
                        if ($value !== null) {
                            continue;
                        }
                        $value = new AttributeValue;
                        $value->attribute_id = $attribute->id;
                        $value->sort_order = $valueOrder + 1;
                        $value->color_hex = $valueDefinition[2] ?? null;
                        $value->translateOrNew('en')->label = $labelEn;
                        $value->translateOrNew('en')->value = $labelEn;
                        $value->translateOrNew('ar')->label = $labelAr;
                        $value->translateOrNew('ar')->value = $labelAr;
                        $value->save();
                        $valuesCreated++;
                    }
                }
            }
        }

        $this->seedStatistics('AttributeCatalogSeeder', [
            'Tenants seeded' => $tenants->count(),
            'Groups created' => $groupsCreated,
            'Attributes created' => $attributesCreated,
            'Values created' => $valuesCreated,
        ]);
    }

    /** @return array<int, array{string, string, array<int, array{string, string, AttributeType, array}>}> */
    private function catalog(): array
    {
        return [
            ['Clothing & footwear', 'الملابس والأحذية', [
                ['Size', 'المقاس', AttributeType::SELECT, [['XS', 'صغير جدًا'], ['S', 'صغير'], ['M', 'متوسط'], ['L', 'كبير'], ['XL', 'كبير جدًا'], ['XXL', 'كبير جدًا جدًا']]],
                ['Shoe size (EU)', 'مقاس الحذاء (أوروبي)', AttributeType::SELECT, array_map(fn ($size) => [(string) $size, (string) $size], range(36, 46))],
                ['Fit', 'القصة', AttributeType::SELECT, [['Slim', 'ضيق'], ['Regular', 'عادي'], ['Relaxed', 'واسع'], ['Oversized', 'فضفاض']]],
                ['Pattern', 'النقشة', AttributeType::SELECT, [['Solid', 'سادة'], ['Striped', 'مخطط'], ['Checked', 'مربعات'], ['Floral', 'زهور'], ['Printed', 'مطبوع']]],
                ['Gender', 'الفئة', AttributeType::SELECT, [['Women', 'نساء'], ['Men', 'رجال'], ['Unisex', 'للجنسين'], ['Kids', 'أطفال']]],
            ]],
            ['Appearance', 'المظهر', [
                ['Color', 'اللون', AttributeType::COLOR, [['Black', 'أسود', '#000000'], ['White', 'أبيض', '#FFFFFF'], ['Red', 'أحمر', '#D32F2F'], ['Blue', 'أزرق', '#1976D2'], ['Green', 'أخضر', '#388E3C'], ['Yellow', 'أصفر', '#FBC02D'], ['Pink', 'وردي', '#E91E63'], ['Beige', 'بيج', '#D5C5A3'], ['Brown', 'بني', '#795548'], ['Grey', 'رمادي', '#757575'], ['Silver', 'فضي', '#C0C0C0'], ['Gold', 'ذهبي', '#D4AF37']]],
                ['Finish', 'التشطيب', AttributeType::SELECT, [['Matte', 'مطفي'], ['Glossy', 'لامع'], ['Satin', 'ساتان'], ['Textured', 'محبب']]],
                ['Shape', 'الشكل', AttributeType::SELECT, [['Round', 'دائري'], ['Square', 'مربع'], ['Rectangular', 'مستطيل'], ['Oval', 'بيضاوي']]],
            ]],
            ['Materials', 'الخامات', [
                ['Material', 'الخامة', AttributeType::SELECT, [['Cotton', 'قطن'], ['Polyester', 'بوليستر'], ['Leather', 'جلد'], ['Wool', 'صوف'], ['Linen', 'كتان'], ['Denim', 'جينز'], ['Wood', 'خشب'], ['Metal', 'معدن'], ['Glass', 'زجاج'], ['Plastic', 'بلاستيك'], ['Ceramic', 'سيراميك']]],
                ['Fabric care', 'العناية بالقماش', AttributeType::SELECT, [['Machine wash', 'غسيل آلي'], ['Hand wash', 'غسيل يدوي'], ['Dry clean', 'تنظيف جاف']]],
            ]],
            ['Electronics', 'الإلكترونيات', [
                ['Storage capacity', 'سعة التخزين', AttributeType::SELECT, [['64 GB', '٦٤ جيجابايت'], ['128 GB', '١٢٨ جيجابايت'], ['256 GB', '٢٥٦ جيجابايت'], ['512 GB', '٥١٢ جيجابايت'], ['1 TB', '١ تيرابايت']]],
                ['Memory (RAM)', 'الذاكرة العشوائية', AttributeType::SELECT, [['4 GB', '٤ جيجابايت'], ['8 GB', '٨ جيجابايت'], ['16 GB', '١٦ جيجابايت'], ['32 GB', '٣٢ جيجابايت']]],
                ['Screen size', 'حجم الشاشة', AttributeType::SELECT, [['6.1 in', '٦٫١ بوصة'], ['6.7 in', '٦٫٧ بوصة'], ['13 in', '١٣ بوصة'], ['15 in', '١٥ بوصة'], ['24 in', '٢٤ بوصة'], ['55 in', '٥٥ بوصة']]],
                ['Connectivity', 'الاتصال', AttributeType::SELECT, [['Wi-Fi', 'واي فاي'], ['Bluetooth', 'بلوتوث'], ['4G', 'الجيل الرابع'], ['5G', 'الجيل الخامس'], ['Wired', 'سلكي']]],
                ['Plug type', 'نوع القابس', AttributeType::SELECT, [['Type C', 'نوع C'], ['Type G', 'نوع G'], ['USB-C', 'يو إس بي C']]],
            ]],
            ['Home & furniture', 'المنزل والأثاث', [
                ['Bed size', 'مقاس السرير', AttributeType::SELECT, [['Single', 'فردي'], ['Double', 'مزدوج'], ['Queen', 'كوين'], ['King', 'كينج']]],
                ['Assembly required', 'يتطلب تركيبًا', AttributeType::BOOLEAN, [['Yes', 'نعم'], ['No', 'لا']]],
                ['Room', 'الغرفة', AttributeType::SELECT, [['Living room', 'غرفة المعيشة'], ['Bedroom', 'غرفة النوم'], ['Kitchen', 'المطبخ'], ['Bathroom', 'الحمام'], ['Office', 'المكتب']]],
            ]],
            ['Beauty & personal care', 'الجمال والعناية الشخصية', [
                ['Skin type', 'نوع البشرة', AttributeType::SELECT, [['Normal', 'عادية'], ['Dry', 'جافة'], ['Oily', 'دهنية'], ['Combination', 'مختلطة'], ['Sensitive', 'حساسة']]],
                ['Hair type', 'نوع الشعر', AttributeType::SELECT, [['Straight', 'مستقيم'], ['Wavy', 'مموج'], ['Curly', 'مجعد'], ['Coily', 'شديد التجعد']]],
                ['Scent', 'الرائحة', AttributeType::SELECT, [['Unscented', 'بدون عطر'], ['Floral', 'زهري'], ['Fresh', 'منعش'], ['Citrus', 'حمضيات'], ['Woody', 'خشبي']]],
                ['Shade', 'درجة اللون', AttributeType::SELECT, [['Light', 'فاتح'], ['Medium', 'متوسط'], ['Tan', 'قمحي'], ['Deep', 'داكن']]],
            ]],
            ['Food & grocery', 'الطعام والبقالة', [
                ['Flavor', 'النكهة', AttributeType::SELECT, [['Original', 'أصلي'], ['Chocolate', 'شوكولاتة'], ['Vanilla', 'فانيليا'], ['Strawberry', 'فراولة'], ['Lemon', 'ليمون']]],
                ['Dietary preference', 'النظام الغذائي', AttributeType::SELECT, [['Vegan', 'نباتي صرف'], ['Vegetarian', 'نباتي'], ['Gluten-free', 'خالٍ من الغلوتين'], ['Sugar-free', 'خالٍ من السكر']]],
                ['Package quantity', 'عدد القطع', AttributeType::SELECT, [['1 pack', 'عبوة واحدة'], ['2 pack', 'عبوتان'], ['6 pack', '٦ عبوات'], ['12 pack', '١٢ عبوة']]],
            ]],
            ['General specifications', 'مواصفات عامة', [
                ['Condition', 'الحالة', AttributeType::SELECT, [['New', 'جديد'], ['Refurbished', 'مجدد'], ['Used', 'مستعمل']]],
                ['Country of origin', 'بلد المنشأ', AttributeType::TEXT, []],
                ['Model number', 'رقم الطراز', AttributeType::TEXT, []],
                ['Warranty', 'الضمان', AttributeType::SELECT, [['No warranty', 'بدون ضمان'], ['6 months', '٦ أشهر'], ['1 year', 'سنة واحدة'], ['2 years', 'سنتان']]],
            ]],
        ];
    }
}
