<?php

declare(strict_types=1);

namespace Modules\GiftCard\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\GiftCard\App\Http\Resources\User\GiftCardResource;
use Modules\GiftCard\Tests\CreatesGiftCardFixtures;
use Tests\TestCase;

final class PurchasedGiftCardActivationTest extends TestCase
{
    use CreatesGiftCardFixtures,RefreshDatabase;

    public function test_normal_resource_redacts_all_code_secrets(): void
    {
        $card = $this->giftCardFixture();
        $json = json_encode((new GiftCardResource($card))->resolve(request()));
        $this->assertStringNotContainsString((string) $card->code_digest, $json);
        $this->assertStringContainsString('1234', $json);
        $this->assertStringNotContainsString('code_digest', $json);
    }
}
