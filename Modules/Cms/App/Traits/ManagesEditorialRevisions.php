<?php

declare(strict_types=1);

namespace Modules\Cms\App\Traits;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Cms\App\Contracts\ContentBlockServiceInterface;
use Modules\Cms\App\Contracts\NavigationMenuServiceInterface;
use Modules\Cms\App\Http\Requests\Tenant\EditorialRevisionRequest;

trait ManagesEditorialRevisions
{
    abstract protected function getService(): ContentBlockServiceInterface|NavigationMenuServiceInterface;

    /** Register after the permission check so foreign records still return 404 before validation. */
    protected function guardRevisionActions(): void
    {
        $this->middleware(function (Request $request, Closure $next): mixed {
            return $this->guardTenantOwnership((int) $request->route('id')) ?? $next($request);
        })->only(['publish', 'restore']);
    }

    public function publish(EditorialRevisionRequest $request, int $id): JsonResponse
    {
        return $this->editorialResponse(
            fn () => $this->getService()->publish($id, $request->expectedRevision()),
            $this->updatedMessage(),
        );
    }

    public function revisions(int $id): JsonResponse
    {
        return $this->guardTenantOwnership($id) ?? $this->successResponse($this->getService()->revisions($id));
    }

    public function restore(EditorialRevisionRequest $request, int $id, int $revisionId): JsonResponse
    {
        return $this->editorialResponse(
            fn () => $this->getService()->restoreRevision($id, $revisionId, $request->expectedRevision()),
            $this->updatedMessage(),
        );
    }
}
