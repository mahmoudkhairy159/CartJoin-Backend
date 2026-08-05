<?php

declare(strict_types=1);

namespace Modules\GiftCard\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\GiftCard\App\Services\GiftCardService;
use Modules\GiftCard\Tests\CreatesGiftCardFixtures;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

final class GiftCardAdministrationTest extends TestCase
{
    use CreatesGiftCardFixtures,RefreshDatabase;

    public function test_wrong_tenant_public_id_is_not_found(): void
    {
        $card = $this->giftCardFixture();
        $this->expectException(NotFoundHttpException::class);
        app(GiftCardService::class)->showForTenant((int) $card->tenant_id + 999, (string) $card->public_id);
    }
}
