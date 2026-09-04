<?php

declare(strict_types=1);

namespace Modules\Faqs\Database\Seeders;

use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Modules\Faqs\App\Models\Faq;
use Modules\Faqs\App\Models\FaqCategory;
use Modules\Tenant\App\Models\Tenant;

/**
 * Seeds realistic ecommerce FAQ Q&A for every demo tenant (EN + AR).
 *
 * FAQs are linked to categories seeded by FaqCategorySeeder via en.slug.
 * Idempotent by (tenant_id, en.question). Requires TenantSeeder + FaqCategorySeeder.
 */
class FaqSeeder extends Seeder
{
    use ReportsSeederStatistics;

    public function run(): void
    {
        $tenants = Tenant::query()->get(['id', 'code']);

        if ($tenants->isEmpty()) {
            $this->command?->warn('FaqSeeder: no tenants found — run TenantSeeder first.');

            return;
        }

        $created = 0;
        $updated = 0;
        $skipped = 0;

        foreach ($tenants as $tenant) {
            $categoryIds = $this->categoryIdsBySlug((int) $tenant->id);

            if ($categoryIds === []) {
                $this->command?->warn(
                    "FaqSeeder: no FAQ categories for tenant {$tenant->code} — run FaqCategorySeeder first."
                );
                $skipped++;

                continue;
            }

            foreach ($this->faqDefinitions() as $definition) {
                $categoryId = $categoryIds[$definition['category_slug']] ?? null;

                if ($categoryId === null) {
                    $this->command?->warn(
                        "FaqSeeder: missing category slug '{$definition['category_slug']}' for tenant {$tenant->code}."
                    );
                    $skipped++;

                    continue;
                }

                $faq = Faq::withoutGlobalScopes()
                    ->where('tenant_id', $tenant->id)
                    ->whereHas('translations', function ($query) use ($definition): void {
                        $query->where('locale', 'en')
                            ->where('question', $definition['question:en']);
                    })
                    ->first();

                $existed = $faq !== null;

                if ($faq === null) {
                    $faq = new Faq;
                    $faq->tenant_id = $tenant->id;
                }

                $faq->faq_category_id = $categoryId;
                $faq->sort_order = $definition['sort_order'];
                $faq->is_active = $definition['is_active'];

                $faq->translateOrNew('en')->question = $definition['question:en'];
                $faq->translateOrNew('en')->answer = $definition['answer:en'];
                $faq->translateOrNew('ar')->question = $definition['question:ar'];
                $faq->translateOrNew('ar')->answer = $definition['answer:ar'];
                $faq->save();

                $existed ? $updated++ : $created++;
            }
        }

        $this->seedStatistics('FaqSeeder', [
            'Tenants seeded' => $tenants->count(),
            'FAQs created' => $created,
            'FAQs updated' => $updated,
            'FAQs skipped' => $skipped,
            'FAQs in database' => Faq::withoutGlobalScopes()->count(),
        ]);
    }

    /**
     * @return array<string, int>
     */
    private function categoryIdsBySlug(int $tenantId): array
    {
        $categories = FaqCategory::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->with(['translations' => fn ($q) => $q->where('locale', 'en')])
            ->get();

        $map = [];

        foreach ($categories as $category) {
            $slug = $category->translate('en')?->slug;

            if ($slug !== null) {
                $map[$slug] = (int) $category->id;
            }
        }

        return $map;
    }

    /**
     * @return list<array{
     *     category_slug: string,
     *     sort_order: int,
     *     is_active: int,
     *     question:en: string,
     *     answer:en: string,
     *     question:ar: string,
     *     answer:ar: string
     * }>
     */
    private function faqDefinitions(): array
    {
        return [
            // ── Orders & Shipping ──────────────────────────────────────────
            [
                'category_slug' => 'orders-shipping',
                'sort_order' => 1,
                'is_active' => Faq::IS_ACTIVE,
                'question:en' => 'How do I track my order?',
                'answer:en' => 'After your order is confirmed, you will receive an email with a tracking number. You can also track your order from the Orders section in your account dashboard. Tracking updates usually appear within 24 hours of shipment.',
                'question:ar' => 'كيف أتتبع طلبي؟',
                'answer:ar' => 'بعد تأكيد طلبك ستصلك رسالة بريد إلكتروني برقم التتبع. يمكنك أيضاً تتبع الطلب من قسم الطلبات في لوحة حسابك. عادةً تظهر تحديثات التتبع خلال 24 ساعة من الشحن.',
            ],
            [
                'category_slug' => 'orders-shipping',
                'sort_order' => 2,
                'is_active' => Faq::IS_ACTIVE,
                'question:en' => 'How long does delivery take?',
                'answer:en' => 'Standard delivery typically takes 2–5 business days within major cities, and 5–10 business days for remote areas. Express shipping (1–2 business days) is available at checkout where supported. Delivery estimates are shown before you place your order.',
                'question:ar' => 'كم يستغرق التوصيل؟',
                'answer:ar' => 'عادةً يستغرق التوصيل العادي من 2 إلى 5 أيام عمل داخل المدن الرئيسية، ومن 5 إلى 10 أيام عمل للمناطق البعيدة. الشحن السريع (1–2 يوم عمل) متاح عند الدفع حيث يُدعم. تظهر تقديرات التوصيل قبل إتمام الطلب.',
            ],
            [
                'category_slug' => 'orders-shipping',
                'sort_order' => 3,
                'is_active' => Faq::IS_ACTIVE,
                'question:en' => 'Can I change or cancel my order after placing it?',
                'answer:en' => 'You can cancel or request changes while the order status is still Pending or Processing. Once the order is shipped, cancellation is no longer available — please use our returns flow instead. Open the order details page and choose Cancel Order, or contact support if the option is unavailable.',
                'question:ar' => 'هل يمكنني تعديل أو إلغاء طلبي بعد تقديمه؟',
                'answer:ar' => 'يمكنك الإلغاء أو طلب التعديل طالما حالة الطلب ما زالت قيد الانتظار أو قيد المعالجة. بعد الشحن لا يمكن الإلغاء — استخدم مسار المرتجعات بدلاً من ذلك. افتح تفاصيل الطلب واختر إلغاء الطلب، أو تواصل مع الدعم إذا لم يتوفر الخيار.',
            ],
            [
                'category_slug' => 'orders-shipping',
                'sort_order' => 4,
                'is_active' => Faq::IS_ACTIVE,
                'question:en' => 'Do you ship internationally?',
                'answer:en' => 'Shipping availability depends on the store and the vendors fulfilling your cart. At checkout we only show destinations and rates that are supported for your items. Duties and taxes for cross-border orders may apply and are calculated where required.',
                'question:ar' => 'هل تشحنون دولياً؟',
                'answer:ar' => 'توفر الشحن يعتمد على المتجر والبائعين الذين يوفّون سلة مشترياتك. عند الدفع نعرض فقط الوجهات والأسعار المدعومة لعناصرك. قد تُطبق رسوم وضرائب على الطلبات عبر الحدود وتُحسب عند الاقتضاء.',
            ],

            // ── Payments & Refunds ─────────────────────────────────────────
            [
                'category_slug' => 'payments-refunds',
                'sort_order' => 1,
                'is_active' => Faq::IS_ACTIVE,
                'question:en' => 'What payment methods do you accept?',
                'answer:en' => 'We accept major credit and debit cards (Visa, Mastercard), digital wallets where enabled, cash on delivery (selected areas), and store credit or gift cards when available. Available methods are listed at checkout based on your location and order total.',
                'question:ar' => 'ما طرق الدفع المقبولة؟',
                'answer:ar' => 'نقبل بطاقات الائتمان والخصم الرئيسية (فيزا، ماستركارد)، والمحافظ الرقمية عند تفعيلها، والدفع عند الاستلام في مناطق محددة، ورصيد المتجر أو بطاقات الهدايا عند التوفر. تُعرض الطرق المتاحة عند الدفع حسب موقعك وإجمالي الطلب.',
            ],
            [
                'category_slug' => 'payments-refunds',
                'sort_order' => 2,
                'is_active' => Faq::IS_ACTIVE,
                'question:en' => 'When will I receive my refund?',
                'answer:en' => 'Approved refunds are usually processed within 3–7 business days. Card refunds appear according to your bank’s timeline (often 5–14 business days). Store-credit refunds are credited immediately after approval. You will receive an email confirmation when the refund is issued.',
                'question:ar' => 'متى أستلم مبلغ الاسترداد؟',
                'answer:ar' => 'عادةً تُعالج عمليات الاسترداد المعتمدة خلال 3–7 أيام عمل. تظهر استردادات البطاقة وفق جدول بنكك (غالباً 5–14 يوم عمل). استرداد رصيد المتجر يُضاف فوراً بعد الموافقة. ستصلك رسالة تأكيد عند إصدار الاسترداد.',
            ],
            [
                'category_slug' => 'payments-refunds',
                'sort_order' => 3,
                'is_active' => Faq::IS_ACTIVE,
                'question:en' => 'My payment was charged but the order was not created. What should I do?',
                'answer:en' => 'Occasionally a payment authorization succeeds while order creation fails. Check your Orders list first; if nothing appears within 15 minutes, contact support with the payment reference from your bank or wallet statement. We will either complete the order or reverse the charge.',
                'question:ar' => 'تم خصم المبلغ دون إنشاء الطلب. ماذا أفعل؟',
                'answer:ar' => 'أحياناً ينجح تفويض الدفع بينما يفشل إنشاء الطلب. راجع قائمة طلباتك أولاً؛ إذا لم يظهر شيء خلال 15 دقيقة، تواصل مع الدعم مع مرجع الدفع من كشف حسابك. سنكمل الطلب أو نعكس الخصم.',
            ],
            [
                'category_slug' => 'payments-refunds',
                'sort_order' => 4,
                'is_active' => Faq::IS_ACTIVE,
                'question:en' => 'Is cash on delivery available?',
                'answer:en' => 'Cash on delivery (COD) is available in selected cities and for eligible order amounts. If COD is supported for your address, it will appear as a payment option at checkout. A small COD fee may apply and is shown before you confirm.',
                'question:ar' => 'هل الدفع عند الاستلام متاح؟',
                'answer:ar' => 'الدفع عند الاستلام متاح في مدن محددة ولحدود طلب مؤهلة. إذا كان مدعوماً لعنوانك سيظهر كخيار دفع عند إتمام الشراء. قد تُطبق رسوم بسيطة وتظهر قبل التأكيد.',
            ],

            // ── Returns & Exchanges ────────────────────────────────────────
            [
                'category_slug' => 'returns-exchanges',
                'sort_order' => 1,
                'is_active' => Faq::IS_ACTIVE,
                'question:en' => 'What is your return policy?',
                'answer:en' => 'Most items can be returned within 14 days of delivery if they are unused, in original packaging, and with tags attached. Perishable goods, personalized items, and intimate apparel may be non-returnable. Start a return from the order details page under Request Return.',
                'question:ar' => 'ما سياسة الإرجاع لديكم؟',
                'answer:ar' => 'يمكن إرجاع معظم المنتجات خلال 14 يوماً من الاستلام إذا كانت غير مستخدمة وفي عبوتها الأصلية مع الملصقات. السلع القابلة للتلف والمنتجات المخصصة والملابس الداخلية قد تكون غير قابلة للإرجاع. ابدأ الإرجاع من تفاصيل الطلب عبر طلب إرجاع.',
            ],
            [
                'category_slug' => 'returns-exchanges',
                'sort_order' => 2,
                'is_active' => Faq::IS_ACTIVE,
                'question:en' => 'How do I exchange an item for a different size or color?',
                'answer:en' => 'Open the delivered order, select the item, and choose Exchange. Pick the new size or color if stock is available. Once the original item is received and inspected, we ship the replacement. If the variant is out of stock, you can request a refund instead.',
                'question:ar' => 'كيف أستبدل منتجاً بمقاس أو لون مختلف؟',
                'answer:ar' => 'افتح الطلب المُسلَّم، اختر المنتج، ثم اختر استبدال. حدد المقاس أو اللون الجديد إذا كان متوفراً. بعد استلام المنتج الأصلي وفحصه نشحن البديل. إذا نفد المخزون يمكنك طلب استرداد بدلاً من ذلك.',
            ],
            [
                'category_slug' => 'returns-exchanges',
                'sort_order' => 3,
                'is_active' => Faq::IS_ACTIVE,
                'question:en' => 'Who pays for return shipping?',
                'answer:en' => 'If the return is due to a defect, wrong item, or our error, return shipping is free. For change-of-mind returns, the customer typically covers return shipping unless a free-returns promotion applies. Exact terms are shown when you submit the return request.',
                'question:ar' => 'من يتحمل تكلفة شحن المرتجع؟',
                'answer:ar' => 'إذا كان الإرجاع بسبب عيب أو منتج خاطئ أو خطأ من جانبنا، فالشحن مجاني. لإرجاع تغيير الرأي عادةً يتحمل العميل تكلفة الشحن ما لم ينطبق عرض إرجاع مجاني. تظهر الشروط الدقيقة عند تقديم طلب الإرجاع.',
            ],

            // ── Account & Security ─────────────────────────────────────────
            [
                'category_slug' => 'account-security',
                'sort_order' => 1,
                'is_active' => Faq::IS_ACTIVE,
                'question:en' => 'How do I reset my password?',
                'answer:en' => 'On the login page, tap Forgot Password, enter your registered email or phone, and follow the reset link or OTP we send. For security, reset links expire after a short time. If you no longer have access to that email or phone, contact support for identity verification.',
                'question:ar' => 'كيف أعيد تعيين كلمة المرور؟',
                'answer:ar' => 'في صفحة تسجيل الدخول اختر نسيت كلمة المرور، أدخل البريد أو الهاتف المسجل، واتبع رابط إعادة التعيين أو رمز التحقق. لأسباب أمنية تنتهي صلاحية الروابط سريعاً. إذا لم يعد بإمكانك الوصول للبريد أو الهاتف، تواصل مع الدعم للتحقق من الهوية.',
            ],
            [
                'category_slug' => 'account-security',
                'sort_order' => 2,
                'is_active' => Faq::IS_ACTIVE,
                'question:en' => 'How do I update my delivery addresses?',
                'answer:en' => 'Go to Account → Addresses to add, edit, or delete saved addresses. You can set a default shipping address for faster checkout. Address changes apply to future orders only; in-progress orders keep the address used at checkout.',
                'question:ar' => 'كيف أحدّث عناوين التوصيل؟',
                'answer:ar' => 'انتقل إلى الحساب ← العناوين لإضافة أو تعديل أو حذف العناوين المحفوظة. يمكنك تعيين عنوان شحن افتراضي لتسريع الدفع. التعديلات تطبق على الطلبات المستقبلية فقط؛ الطلبات الجارية تحتفظ بالعنوان المستخدم عند الدفع.',
            ],
            [
                'category_slug' => 'account-security',
                'sort_order' => 3,
                'is_active' => Faq::IS_ACTIVE,
                'question:en' => 'Is my personal and payment data secure?',
                'answer:en' => 'Yes. We use encrypted connections (HTTPS) for all account and checkout traffic. Card details are processed by certified payment providers and are never stored in full on our servers. We never ask for your password or OTP via email or chat.',
                'question:ar' => 'هل بياناتي الشخصية وبيانات الدفع آمنة؟',
                'answer:ar' => 'نعم. نستخدم اتصالات مشفرة (HTTPS) لكل حركة الحساب والدفع. تُعالج بيانات البطاقات عبر مزودي دفع معتمدين ولا تُخزَّن بالكامل على خوادمنا. لن نطلب كلمة مرورك أو رمز التحقق عبر البريد أو الدردشة.',
            ],

            // ── Products & Vendors ─────────────────────────────────────────
            [
                'category_slug' => 'products-vendors',
                'sort_order' => 1,
                'is_active' => Faq::IS_ACTIVE,
                'question:en' => 'Why are products in my cart sold by different vendors?',
                'answer:en' => 'This marketplace lets multiple approved vendors sell on the same storefront. Items from different vendors may ship separately and can have different delivery timelines. Your order summary shows each vendor’s subtotal and shipping when applicable.',
                'question:ar' => 'لماذا تُباع منتجات سلة مشترياتي من بائعين مختلفين؟',
                'answer:ar' => 'هذه المنصة تتيح لبائعين معتمدين متعددين البيع على نفس واجهة المتجر. قد تُشحن منتجات البائعين المختلفين بشكل منفصل وبمواعيد توصيل مختلفة. ملخص طلبك يعرض الإجمالي الفرعي والشحن لكل بائع عند الاقتضاء.',
            ],
            [
                'category_slug' => 'products-vendors',
                'sort_order' => 2,
                'is_active' => Faq::IS_ACTIVE,
                'question:en' => 'How do I know if a product is in stock?',
                'answer:en' => 'Product pages show live availability. If an item is out of stock, Add to Cart is disabled and you may see a Notify Me option when enabled. Stock can change quickly during promotions, so availability is confirmed again at checkout.',
                'question:ar' => 'كيف أعرف إذا كان المنتج متوفراً؟',
                'answer:ar' => 'صفحات المنتجات تعرض التوفر الحالي. إذا نفد المخزون يُعطَّل زر الإضافة إلى السلة وقد يظهر خيار أعلمني عند التفعيل. يمكن أن يتغير المخزون بسرعة أثناء العروض، لذا يُؤكَّد التوفر مجدداً عند الدفع.',
            ],
            [
                'category_slug' => 'products-vendors',
                'sort_order' => 3,
                'is_active' => Faq::IS_ACTIVE,
                'question:en' => 'Can I leave a product review?',
                'answer:en' => 'Yes. After an order is delivered, you can rate and review purchased items from the order details or product page. Reviews help other shoppers and must follow our community guidelines (no spam, hate speech, or unrelated links).',
                'question:ar' => 'هل يمكنني كتابة تقييم للمنتج؟',
                'answer:ar' => 'نعم. بعد تسليم الطلب يمكنك تقييم ومراجعة المنتجات من تفاصيل الطلب أو صفحة المنتج. التقييمات تساعد المتسوقين الآخرين ويجب أن تلتزم بإرشادات المجتمع (بدون رسائل مزعجة أو خطاب كراهية أو روابط غير ذات صلة).',
            ],

            // ── Promotions & Loyalty ───────────────────────────────────────
            [
                'category_slug' => 'promotions-loyalty',
                'sort_order' => 1,
                'is_active' => Faq::IS_ACTIVE,
                'question:en' => 'How do I apply a coupon code?',
                'answer:en' => 'Enter your coupon code in the Coupon or Promo Code field at checkout, then tap Apply. Valid discounts update the order total immediately. Coupons may have minimum spend, product, or date restrictions — the reason is shown if a code cannot be applied.',
                'question:ar' => 'كيف أطبّق كود الخصم؟',
                'answer:ar' => 'أدخل كود الخصم في حقل الكوبون أو الرمز الترويجي عند الدفع ثم اضغط تطبيق. تُحدَّث الخصومات الصالحة الإجمالي فوراً. قد تكون للكوبونات قيود على الحد الأدنى أو المنتجات أو التواريخ — يظهر السبب إذا تعذّر التطبيق.',
            ],
            [
                'category_slug' => 'promotions-loyalty',
                'sort_order' => 2,
                'is_active' => Faq::IS_ACTIVE,
                'question:en' => 'Can I combine coupons with flash sales?',
                'answer:en' => 'Some promotions can be combined and others cannot. Checkout applies the best eligible stack according to store rules. If a coupon conflicts with a flash-sale price, we show a clear message so you can choose how to proceed.',
                'question:ar' => 'هل يمكن الجمع بين الكوبونات وتخفيضات الفلاش؟',
                'answer:ar' => 'بعض العروض قابلة للجمع وبعضها غير قابل. يطبّق الدفع أفضل تجميع مؤهل وفق قواعد المتجر. إذا تعارض كوبون مع سعر تخفيض فلاش نعرض رسالة واضحة لتختار كيفية المتابعة.',
            ],
            [
                'category_slug' => 'promotions-loyalty',
                'sort_order' => 3,
                'is_active' => Faq::IS_ACTIVE,
                'question:en' => 'How does the loyalty points program work?',
                'answer:en' => 'You earn points on eligible purchases after the order is completed. Points appear in your Loyalty wallet and can be redeemed for discounts on future orders subject to the program’s conversion rate and minimum redemption. Points may expire — check your loyalty balance for details.',
                'question:ar' => 'كيف يعمل برنامج نقاط الولاء؟',
                'answer:ar' => 'تكسب نقاطاً على المشتريات المؤهلة بعد اكتمال الطلب. تظهر النقاط في محفظة الولاء ويمكن استبدالها بخصومات على الطلبات المستقبلية وفق معدل التحويل والحد الأدنى للاستبدال. قد تنتهي صلاحية النقاط — راجع رصيد الولاء للتفاصيل.',
            ],

            // ── Gift Cards & Store Credit (inactive category sample) ───────
            [
                'category_slug' => 'gift-cards-wallets',
                'sort_order' => 1,
                'is_active' => Faq::IS_INACTIVE,
                'question:en' => 'How do I redeem a gift card?',
                'answer:en' => 'At checkout, open Gift Card / Store Credit, enter the code, and apply the balance. Unused gift-card value remains for future purchases. Gift cards cannot usually be redeemed for cash except where required by local law.',
                'question:ar' => 'كيف أسترد بطاقة هدية؟',
                'answer:ar' => 'عند الدفع افتح بطاقة الهدية / رصيد المتجر، أدخل الرمز، وطبّق الرصيد. يبقى الرصيد غير المستخدم للمشتريات المستقبلية. عادةً لا يمكن استرداد بطاقات الهدايا نقداً إلا حيث يقتضي القانون المحلي.',
            ],
            [
                'category_slug' => 'gift-cards-wallets',
                'sort_order' => 2,
                'is_active' => Faq::IS_INACTIVE,
                'question:en' => 'Where can I see my store credit balance?',
                'answer:en' => 'Your store credit (wallet) balance is available under Account → Wallet. Transaction history shows credits from refunds, promotions, and gift-card redemptions, plus debits used at checkout.',
                'question:ar' => 'أين أرى رصيد متجري؟',
                'answer:ar' => 'رصيد المتجر (المحفظة) متاح ضمن الحساب ← المحفظة. يعرض سجل المعاملات الإضافات من الاستردادات والعروض وبطاقات الهدايا، والخصومات المستخدمة عند الدفع.',
            ],
        ];
    }
}
