<?php

declare(strict_types=1);

namespace Modules\Review\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Notification\App\Models\Notification;
use Modules\Review\App\Enums\ReviewStatus;
use Modules\Review\App\Events\ReviewSubmitted;
use Modules\Review\App\Listeners\NotifyTenantAdminOfSubmittedReview;
use Modules\Review\App\Models\Review;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use Tests\TestCase;

final class ReviewNotificationRecipientTest extends TestCase
{
    use RefreshDatabase;

    public function test_moderation_notice_reaches_permitted_local_staff_and_never_customers(): void
    {
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => 2, 'permissions' => ['reviews.show']]);
        $recipient = TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]);
        $none = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => 2, 'permissions' => []]);
        TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $none->id]);
        $otherRole = TenantRole::create(['tenant_id' => $other->id, 'permission_type' => 1]);
        TenantAdmin::factory()->create(['tenant_id' => $other->id, 'role_id' => $otherRole->id]);
        User::factory()->create(['tenant_id' => $tenant->id]);
        $review = new Review(['tenant_id' => $tenant->id, 'status' => ReviewStatus::PENDING->value, 'product_id' => 1]);
        $review->id = 123;
        app(NotifyTenantAdminOfSubmittedReview::class)->handle(new ReviewSubmitted($review));
        self::assertSame(1, Notification::count());
        $notice = Notification::firstOrFail();
        self::assertSame(TenantAdmin::class, $notice->user_type);
        self::assertSame((int) $recipient->id, (int) $notice->user_id);
        self::assertSame((int) $tenant->id, (int) $notice->tenant_id);
    }
}
