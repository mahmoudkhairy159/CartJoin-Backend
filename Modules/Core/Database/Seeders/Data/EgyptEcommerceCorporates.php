<?php

declare(strict_types=1);

namespace Modules\Core\Database\Seeders\Data;

use Modules\Tenant\App\Enums\TenantTypeEnum;

/**
 * Static fixture catalog of 50 well-known Egyptian / Egypt-facing e-commerce
 * and omnichannel retail brands used by actor seeders (tenants, vendors,
 * admins, users). Seed-only domains (*.seed.test) — not real credentials.
 *
 * @phpstan-type Corporate array{
 *     code: string,
 *     slug: string,
 *     name_en: string,
 *     name_ar: string,
 *     type: TenantTypeEnum,
 *     domain: string,
 *     website: string,
 *     description_en: string,
 *     description_ar: string,
 *     owner_name: string,
 *     owner_title: string,
 *     admin_name: string,
 *     customer_name: string,
 *     platform_admin_name: string,
 *     platform_admin_role: string
 * }
 */
final class EgyptEcommerceCorporates
{
    /**
     * @return list<Corporate>
     */
    public static function all(): array
    {
        return [
            self::row(4, 'amazon-egypt', 'Amazon Egypt', 'أمازون مصر', TenantTypeEnum::RETAILER, 'amazon.eg', 'Marketplace and general merchandise (ex-Souq)'),
            self::row(5, 'noon-egypt', 'Noon Egypt', 'نون مصر', TenantTypeEnum::RETAILER, 'noon.com', 'Regional marketplace with fast delivery'),
            self::row(6, 'jumia-egypt', 'Jumia Egypt', 'جوميا مصر', TenantTypeEnum::RETAILER, 'jumia.com.eg', 'Pan-African marketplace with local logistics'),
            self::row(7, 'btech', 'B.TECH', 'بي تك', TenantTypeEnum::RETAILER, 'btech.com', 'Electronics and home appliances omnichannel retailer'),
            self::row(8, 'carrefour-egypt', 'Carrefour Egypt', 'كارفور مصر', TenantTypeEnum::RETAILER, 'carrefouregypt.com', 'Hypermarket grocery and general merchandise'),
            self::row(9, 'raneen', 'Raneen', 'رنين', TenantTypeEnum::RETAILER, 'raneen.com', 'Home appliances and housewares retailer'),
            self::row(10, 'homzmart', 'Homzmart', 'هومزمارت', TenantTypeEnum::RETAILER, 'homzmart.com', 'Furniture and home décor marketplace'),
            self::row(11, 'breadfast', 'Breadfast', 'بريدفاست', TenantTypeEnum::RETAILER, 'breadfast.com', 'Quick-commerce grocery and bakery delivery'),
            self::row(12, 'maxab', 'MaxAB', 'ماكس ايه بي', TenantTypeEnum::WHOLESALER, 'maxab.com', 'B2B grocery distribution for traditional trade'),
            self::row(13, 'rabbit-mart', 'Rabbit Mart', 'رابيت مارت', TenantTypeEnum::RETAILER, 'rabbitmart.com', 'On-demand grocery quick commerce'),
            self::row(14, 'spinneys-egypt', 'Spinneys Egypt', 'سبينيس مصر', TenantTypeEnum::RETAILER, 'spinneys-egypt.com', 'Premium supermarket and online grocery'),
            self::row(15, 'hyperone', 'Hyperone', 'هايبر وان', TenantTypeEnum::RETAILER, 'hyperone.com.eg', 'Hypermarket with online shopping'),
            self::row(16, 'seoudi', 'Seoudi Supermarket', 'سعودي سوبرماركت', TenantTypeEnum::RETAILER, 'seoudi.com', 'Family supermarket chain with delivery'),
            self::row(17, '2b-egypt', '2B Egypt', 'تو بي مصر', TenantTypeEnum::RETAILER, '2b.com.eg', 'Consumer electronics specialty retailer'),
            self::row(18, 'tradeline', 'Tradeline', 'تريدلاين', TenantTypeEnum::RETAILER, 'tradeline.com.eg', 'Electronics and appliances stores'),
            self::row(19, 'extra-stores', 'Extra Stores Egypt', 'إكسترا مصر', TenantTypeEnum::RETAILER, 'extra.com', 'Consumer electronics and entertainment'),
            self::row(20, 'decathlon-egypt', 'Decathlon Egypt', 'ديكاتلون مصر', TenantTypeEnum::RETAILER, 'decathlon.com.eg', 'Sporting goods omnichannel retailer'),
            self::row(21, 'lc-waikiki-egypt', 'LC Waikiki Egypt', 'إل سي وايكيكي مصر', TenantTypeEnum::FRANCHISE, 'lcwaikiki.com', 'Value fashion apparel retailer'),
            self::row(22, 'yodawy', 'Yodawy', 'يوداوي', TenantTypeEnum::SERVICE_PROVIDER, 'yodawy.com', 'Digital pharmacy and healthcare marketplace'),
            self::row(23, 'elmenus', 'Elmenus', 'المنيو', TenantTypeEnum::SERVICE_PROVIDER, 'elmenus.com', 'Food discovery and restaurant ordering'),
            self::row(24, 'talabat-egypt', 'Talabat Egypt', 'طلبات مصر', TenantTypeEnum::SERVICE_PROVIDER, 'talabat.com', 'Food and grocery delivery platform'),
            self::row(25, 'gourmet-egypt', 'Gourmet Egypt', 'جورميه مصر', TenantTypeEnum::RETAILER, 'gourmetegypt.com', 'Premium grocery and specialty foods'),
            self::row(26, 'kheir-zaman', 'Kheir Zaman', 'خير زمان', TenantTypeEnum::RETAILER, 'kheirzaman.com', 'Discount supermarket chain'),
            self::row(27, 'metro-markets', 'Metro Market Egypt', 'مترو ماركت', TenantTypeEnum::RETAILER, 'metro-markets.com', 'Cash-and-carry and retail grocery'),
            self::row(28, 'awfar', 'Awfar', 'أوفر', TenantTypeEnum::RETAILER, 'awfar.com', 'Value grocery and household essentials'),
            self::row(29, 'manzzeli', 'Manzzeli', 'منزلي', TenantTypeEnum::RETAILER, 'manzzeli.com', 'Home essentials e-commerce'),
            self::row(30, 'cairo-cart', 'CairoCart', 'كايرو كارت', TenantTypeEnum::RETAILER, 'cairocart.com', 'Electronics and appliances e-commerce'),
            self::row(31, 'watches-prime', 'Watches Prime', 'ووتشز برايم', TenantTypeEnum::RETAILER, 'watchesprime.com', 'Watches and luxury accessories'),
            self::row(32, 'okhtein', 'Okhtein', 'أختين', TenantTypeEnum::MANUFACTURER, 'okhtein.com', 'Egyptian designer handbags and accessories'),
            self::row(33, 'ed-furniture', 'ED Furniture', 'إي دي للأثاث', TenantTypeEnum::RETAILER, 'edfurniture.com', 'Furniture and homeware trading'),
            self::row(34, 'hanimex', 'Hanimex', 'هانيمكس', TenantTypeEnum::WHOLESALER, 'hanimex.com', 'Household appliances distribution'),
            self::row(35, 'el-araby', 'El Araby Group', 'مجموعة العربي', TenantTypeEnum::MANUFACTURER, 'elarabygroup.com', 'Home appliances manufacturing and retail'),
            self::row(36, 'unionaire', 'Unionaire', 'يونيون اير', TenantTypeEnum::MANUFACTURER, 'unionaire.com', 'Air conditioning and home appliances'),
            self::row(37, 'fresh-electric', 'Fresh Electric', 'فريش إليكتريك', TenantTypeEnum::MANUFACTURER, 'fresh.com.eg', 'Egyptian home appliances brand'),
            self::row(38, 'shein-egypt', 'SHEIN Egypt', 'شي إن مصر', TenantTypeEnum::DROPSHIPPER, 'shein.com', 'Fast-fashion online apparel'),
            self::row(39, 'defacto-egypt', 'DeFacto Egypt', 'ديفاكتو مصر', TenantTypeEnum::FRANCHISE, 'defacto.com', 'Fashion apparel retailer'),
            self::row(40, 'centrepoint-egypt', 'Centrepoint Egypt', 'سنتربوينت مصر', TenantTypeEnum::FRANCHISE, 'centrepointstores.com', 'Family fashion and home lifestyle'),
            self::row(41, 'max-fashion-egypt', 'Max Fashion Egypt', 'ماكس فاشون مصر', TenantTypeEnum::FRANCHISE, 'maxfashion.com', 'Value fashion for family'),
            self::row(42, 'ikea-egypt', 'IKEA Egypt', 'ايكيا مصر', TenantTypeEnum::FRANCHISE, 'ikea.com.eg', 'Furniture and home furnishing'),
            self::row(43, 'ace-egypt', 'ACE Hardware Egypt', 'إيس هاردوير مصر', TenantTypeEnum::FRANCHISE, 'aceegypt.com', 'Home improvement and hardware'),
            self::row(44, 'virgin-egypt', 'Virgin Megastore Egypt', 'فيرجن ميجاستور مصر', TenantTypeEnum::RETAILER, 'virginmegastore.me', 'Entertainment, electronics and lifestyle'),
            self::row(45, 'practika', 'Practika', 'براكتيكا', TenantTypeEnum::RETAILER, 'practika.com.eg', 'Office supplies and stationery'),
            self::row(46, 'cartona', 'Cartona', 'كارتونا', TenantTypeEnum::WHOLESALER, 'cartona.com', 'B2B FMCG ordering for retailers'),
            self::row(47, 'tagerly', 'Tagerly', 'تاجرلي', TenantTypeEnum::DROPSHIPPER, 'tagerly.com', 'Dropshipping and social commerce tools'),
            self::row(48, 'brimore', 'Brimore', 'برايمور', TenantTypeEnum::SERVICE_PROVIDER, 'brimore.com', 'Social commerce and reseller network'),
            self::row(49, 'fawry-plus', 'Fawry Plus Shop', 'فوري بلس شوب', TenantTypeEnum::SERVICE_PROVIDER, 'fawry.com', 'Payments-enabled retail and bill pay shop'),
            self::row(50, 'valu-shop', 'valU Shop', 'فالو شوب', TenantTypeEnum::SERVICE_PROVIDER, 'valu.com.eg', 'BNPL-enabled consumer shopping'),
            self::row(51, 'contact-stores', 'Contact Stores', 'كونتاكت ستورز', TenantTypeEnum::RETAILER, 'contact.eg', 'Consumer electronics and mobile retail'),
            self::row(52, 'pawsket', 'Pawsket', 'باوسكت', TenantTypeEnum::RETAILER, 'pawsket.com', 'Pet products e-commerce'),
            self::row(53, 'zumra-food', 'Zumra Food', 'زمرة فود', TenantTypeEnum::WHOLESALER, 'zumrafood.com', 'Foodservice and wholesale food marketplace'),
        ];
    }

    /**
     * @return Corporate
     */
    private static function row(
        int $index,
        string $slug,
        string $nameEn,
        string $nameAr,
        TenantTypeEnum $type,
        string $websiteHost,
        string $descriptionEn,
    ): array {
        $code = sprintf('TEN%03d', $index);
        $domain = $slug.'.seed.test';
        $names = self::egyptianNames();
        $nameSet = $names[($index - 4) % count($names)];

        $descriptionAr = match ($slug) {
            'amazon-egypt' => 'سوق إلكتروني وبضائع عامة (سوق سابقاً)',
            'noon-egypt' => 'سوق إقليمي مع توصيل سريع',
            'jumia-egypt' => 'سوق أفريقي مع لوجستيات محلية',
            'btech' => 'تجزئة إلكترونيات وأجهزة منزلية متعددة القنوات',
            'carrefour-egypt' => 'هايبر ماركت للبقالة والبضائع العامة',
            'raneen' => 'تجزئة أجهزة منزلية وأدوات منزلية',
            'homzmart' => 'سوق أثاث وديكور منزلي',
            'breadfast' => 'توصيل بقالة ومخبوزات سريع',
            'maxab' => 'توزيع بقالة B2B للتجارة التقليدية',
            'rabbit-mart' => 'تجارة بقالة سريعة عند الطلب',
            'spinneys-egypt' => 'سوبرماركت فاخر وبقالة أونلاين',
            'hyperone' => 'هايبر ماركت مع تسوق إلكتروني',
            'seoudi' => 'سلسلة سوبرماركت عائلية مع توصيل',
            '2b-egypt' => 'تجزئة إلكترونيات استهلاكية متخصصة',
            'tradeline' => 'متاجر إلكترونيات وأجهزة منزلية',
            'extra-stores' => 'إلكترونيات استهلاكية وترفيه',
            'decathlon-egypt' => 'تجزئة معدات رياضية متعددة القنوات',
            'lc-waikiki-egypt' => 'تجزئة أزياء بأسعار مناسبة',
            'yodawy' => 'صيدلية رقمية وسوق رعاية صحية',
            'elmenus' => 'اكتشاف طعام وطلب مطاعم',
            'talabat-egypt' => 'منصة توصيل طعام وبقالة',
            'gourmet-egypt' => 'بقالة فاخرة وأطعمة تخصصية',
            'kheir-zaman' => 'سلسلة سوبرماركت مخفضة',
            'metro-markets' => 'كاش آند كاري وبقالة تجزئة',
            'awfar' => 'بقالة ومستلزمات منزلية اقتصادية',
            'manzzeli' => 'تجارة إلكترونية للمستلزمات المنزلية',
            'cairo-cart' => 'تجارة إلكترونيات وأجهزة منزلية',
            'watches-prime' => 'ساعات وإكسسوارات فاخرة',
            'okhtein' => 'حقائب وإكسسوارات تصميم مصرية',
            'ed-furniture' => 'تجارة أثاث ومنتجات منزلية',
            'hanimex' => 'توزيع أجهزة منزلية',
            'el-araby' => 'تصنيع وتجزئة أجهزة منزلية',
            'unionaire' => 'تكييف وأجهزة منزلية',
            'fresh-electric' => 'علامة أجهزة منزلية مصرية',
            'shein-egypt' => 'أزياء سريعة أونلاين',
            'defacto-egypt' => 'تجزئة ملابس أزياء',
            'centrepoint-egypt' => 'أزياء عائلية ونمط حياة منزلي',
            'max-fashion-egypt' => 'أزياء اقتصادية للعائلة',
            'ikea-egypt' => 'أثاث وتأثيث منزلي',
            'ace-egypt' => 'تحسين المنزل وأدوات',
            'virgin-egypt' => 'ترفيه وإلكترونيات ونمط حياة',
            'practika' => 'مستلزمات مكتبية وقرطاسية',
            'cartona' => 'طلب FMCG بالجملة لبائعي التجزئة',
            'tagerly' => 'أدوات دروبشيبينغ وتجارة اجتماعية',
            'brimore' => 'تجارة اجتماعية وشبكة موزعين',
            'fawry-plus' => 'تجزئة مدفوعات ودفع فواتير',
            'valu-shop' => 'تسوق استهلاكي بالتقسيط',
            'contact-stores' => 'تجزئة إلكترونيات وموبايلات',
            'pawsket' => 'تجارة إلكترونية لمنتجات الحيوانات الأليفة',
            'zumra-food' => 'سوق جملة أغذية وخدمات طعام',
            default => 'شركة تجارة إلكترونية مصرية',
        };

        return [
            'code' => $code,
            'slug' => $slug,
            'name_en' => $nameEn,
            'name_ar' => $nameAr,
            'type' => $type,
            'domain' => $domain,
            'website' => 'https://www.'.$websiteHost,
            'description_en' => $descriptionEn,
            'description_ar' => $descriptionAr,
            'owner_name' => $nameSet['owner'],
            'owner_title' => $nameSet['title'],
            'admin_name' => $nameSet['admin'],
            'customer_name' => $nameSet['customer'],
            'platform_admin_name' => $nameSet['platform'],
            'platform_admin_role' => $index % 2 === 0 ? 'supervisor' : 'operations',
        ];
    }

    /**
     * @return list<array{owner: string, title: string, admin: string, customer: string, platform: string}>
     */
    private static function egyptianNames(): array
    {
        return [
            ['owner' => 'Ahmed Hassan', 'title' => 'General Manager', 'admin' => 'Sara Mahmoud', 'customer' => 'Youssef Ali', 'platform' => 'Nour El-Din'],
            ['owner' => 'Fatma Ibrahim', 'title' => 'Store Director', 'admin' => 'Omar Khalil', 'customer' => 'Mariam Saeed', 'platform' => 'Hana Farouk'],
            ['owner' => 'Mohamed Salah', 'title' => 'Operations Lead', 'admin' => 'Layla Mostafa', 'customer' => 'Karim Nabil', 'platform' => 'Tarek Adel'],
            ['owner' => 'Nourhan Adel', 'title' => 'Retail Manager', 'admin' => 'Hassan Fathy', 'customer' => 'Dina Ramy', 'platform' => 'Yasmin Hossam'],
            ['owner' => 'Khaled Mansour', 'title' => 'Commercial Director', 'admin' => 'Rania Samir', 'customer' => 'Amr Tarek', 'platform' => 'Mostafa Gamal'],
            ['owner' => 'Heba Youssef', 'title' => 'E-commerce Head', 'admin' => 'Mahmoud Reda', 'customer' => 'Salma Wael', 'platform' => 'Aya Magdy'],
            ['owner' => 'Amr El-Sayed', 'title' => 'Marketplace Lead', 'admin' => 'Nadine Fouad', 'customer' => 'Hany Zaki', 'platform' => 'Ibrahim Lotfy'],
            ['owner' => 'Dina Magdy', 'title' => 'Catalog Manager', 'admin' => 'Sherif Anwar', 'customer' => 'Noha Bassem', 'platform' => 'Farida Samy'],
            ['owner' => 'Tamer Ashraf', 'title' => 'Supply Chain Lead', 'admin' => 'Mona Hisham', 'customer' => 'Walid Essam', 'platform' => 'Ramy Kamel'],
            ['owner' => 'Salma Fawzy', 'title' => 'Customer Success', 'admin' => 'Bassem Nour', 'customer' => 'Ingy Ashraf', 'platform' => 'Ghada Refaat'],
            ['owner' => 'Hossam Kamal', 'title' => 'Branch Operations', 'admin' => 'Aya Soliman', 'customer' => 'Ziad Emad', 'platform' => 'Karim Shawky'],
            ['owner' => 'Mai Abdelrahman', 'title' => 'Merchandising Lead', 'admin' => 'Adel Mourad', 'customer' => 'Farah Nader', 'platform' => 'Lina Osama'],
            ['owner' => 'Walid Saad', 'title' => 'Logistics Manager', 'admin' => 'Hanaa Ehab', 'customer' => 'Omar Sherif', 'platform' => 'Sherine Fathy'],
            ['owner' => 'Rasha Nabil', 'title' => 'Digital Retail Lead', 'admin' => 'Yasser Helmy', 'customer' => 'Nourhan Adel', 'platform' => 'Ahmed Zaki'],
            ['owner' => 'Ehab Galal', 'title' => 'Franchise Manager', 'admin' => 'Dalia Kamal', 'customer' => 'Tarek Fouad', 'platform' => 'Mona Adel'],
            ['owner' => 'Yasmine Lotfy', 'title' => 'Brand Director', 'admin' => 'Karim Wagih', 'customer' => 'Heba Samy', 'platform' => 'Nader Hany'],
            ['owner' => 'Sherif Osman', 'title' => 'Sales Director', 'admin' => 'Ingy Maher', 'customer' => 'Mostafa Ali', 'platform' => 'Huda Tamer'],
            ['owner' => 'Noha Refaat', 'title' => 'Store Operations', 'admin' => 'Fady Roshdy', 'customer' => 'Rana Hossam', 'platform' => 'Wael Nabil'],
            ['owner' => 'Magdy Hosny', 'title' => 'Procurement Head', 'admin' => 'Sally Amr', 'customer' => 'Ahmed Fathy', 'platform' => 'Dina Lotfy'],
            ['owner' => 'Amal Sami', 'title' => 'Growth Manager', 'admin' => 'Hisham Adel', 'customer' => 'Mai Khaled', 'platform' => 'Omar Samir'],
            ['owner' => 'Bassem Farid', 'title' => 'Marketplace Ops', 'admin' => 'Nour Ashraf', 'customer' => 'Karim Hani', 'platform' => 'Sara Lotfy'],
            ['owner' => 'Ghada Emad', 'title' => 'Retail Excellence', 'admin' => 'Tamer Nabil', 'customer' => 'Yasmin Reda', 'platform' => 'Hassan Amr'],
            ['owner' => 'Ramy Shawky', 'title' => 'Omnichannel Lead', 'admin' => 'Mariam Wael', 'customer' => 'Ali Mostafa', 'platform' => 'Nadine Samy'],
            ['owner' => 'Farida Helmy', 'title' => 'Customer Experience', 'admin' => 'Ziad Kamal', 'customer' => 'Sara Nabil', 'platform' => 'Mahmoud Fathy'],
            ['owner' => 'Adel Mourad', 'title' => 'Commercial Ops', 'admin' => 'Laila Hossam', 'customer' => 'Hany Adel', 'platform' => 'Rania Nour'],
        ];
    }

    public static function seedPhone(int $index, int $series): string
    {
        // Unique Egyptian mobiles: +20 1X XXXX XXXX (seed ranges, not real lines)
        return sprintf('+2010%02d%06d', $series, 100000 + $index);
    }

    public static function localPhone(int $index, int $series): string
    {
        return sprintf('010%02d%06d', $series, 100000 + $index);
    }
}
