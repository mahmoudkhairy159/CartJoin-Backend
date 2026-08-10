<?php

declare(strict_types=1);

namespace Modules\Faqs\Tests\Feature;

use Illuminate\Http\Request;
use Modules\Faqs\App\Models\Faq;
use Modules\Faqs\App\resources\Tenant\Faq\FaqResource;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

final class FaqsResponseShapeTest extends TestCase
{
    public function test_resource_does_not_leak_preloaded_tenant_relation(): void
    {
        $faq = new Faq(['tenant_id' => 7, 'is_active' => 1, 'sort_order' => 0]);
        $faq->setRelation('tenant', new Tenant(['code' => 'hidden']));
        $payload = (new FaqResource($faq))->toArray(Request::create('/'));

        self::assertArrayNotHasKey('tenant', $payload);
        self::assertArrayNotHasKey('tenant_id', $payload);
    }
}
