<?php

declare(strict_types=1);

namespace Modules\Faqs\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Modules\Faqs\App\Models\FaqCategory;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

final class FaqsScopedValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_exists_rule_never_confirms_another_tenants_category(): void
    {
        $first = Tenant::factory()->create(['is_active' => 1]);
        $second = Tenant::factory()->create(['is_active' => 1]);
        $foreign = FaqCategory::query()->create(['tenant_id' => $second->id, 'is_active' => 1, 'sort_order' => 0]);

        $validator = Validator::make(
            ['faq_category_id' => $foreign->id],
            ['faq_category_id' => [Rule::exists('faq_categories', 'id')->where('tenant_id', $first->id)]],
        );

        self::assertTrue($validator->fails());
    }
}
