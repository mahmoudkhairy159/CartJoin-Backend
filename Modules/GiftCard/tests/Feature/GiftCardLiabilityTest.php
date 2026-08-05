<?php
declare(strict_types=1); namespace Modules\GiftCard\Tests\Feature;
use Illuminate\Foundation\Testing\RefreshDatabase; use Modules\GiftCard\App\Services\GiftCardLiabilityService; use Modules\GiftCard\Tests\CreatesGiftCardFixtures; use Tests\TestCase;
final class GiftCardLiabilityTest extends TestCase { use RefreshDatabase,CreatesGiftCardFixtures; public function test_liability_is_grouped_by_tenant_and_currency(): void{$card=$this->giftCardFixture('42.50');$rows=app(GiftCardLiabilityService::class)->forTenant((int)$card->tenant_id);$this->assertCount(1,$rows);$this->assertSame('42.5',(string)$rows->first()->issued);} }
