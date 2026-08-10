<?php

declare(strict_types=1);

namespace Modules\Cms\App\Traits;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

/**
 * Shared tenant ownership guard for CMS tenant-surface controllers.
 *
 * All three tenant controllers (CmsPage, ContentBlock, NavigationMenu)
 * repeat the same resolvedTenantId() and guardTenantOwnership() pattern.
 * This trait centralises that logic so the controllers stay thin.
 *
 * Requires the using class to define:
 *   - $guard (string)
 *   - getService(): BaseServiceInterface
 *   - notFoundMessage(): string
 *   - errorResponse() (from ApiResponseTrait via BaseController)
 */
trait TenantGuarded
{
    /**
     * Resolve the authenticated tenant's ID from the active guard.
     * Called within action methods — after auth middleware has run.
     */
    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    /**
     * Guard every single-record action against cross-tenant access.
     *
     * Returns 404 — never 403 — when the record is missing OR owned by another
     * tenant, so tenant existence cannot be enumerated (Principle I). The
     * status is decided structurally rather than by sniffing an exception
     * message, which would misclassify under a non-English locale.
     *
     * @return JsonResponse|null Null when the caller owns the record.
     */
    protected function guardTenantOwnership(int $id): ?JsonResponse
    {
        $service = $this->getService();

        try {
            $record = $service->findOneById($id);
        } catch (\Exception) {
            return $this->notFoundResponse();
        }

        return (int) $record->tenant_id === $this->resolvedTenantId()
            ? null
            : $this->notFoundResponse();
    }

    protected function notFoundResponse(): JsonResponse
    {
        return $this->errorResponse([], $this->notFoundMessage(), 404);
    }
}
