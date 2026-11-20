<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use App\Traits\ResolvesTenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\GiftCard\App\Contracts\GiftCardOperationsInterface;
use Modules\GiftCard\App\Enums\GiftCardCaseKind;
use Modules\GiftCard\App\Http\Requests\Operations\GiftCardCaseCommandRequest;
use Modules\GiftCard\App\Http\Requests\Operations\GiftCardOperationsQuery;
use Modules\GiftCard\App\Http\Requests\Operations\StartGiftCardRunRequest;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class GiftCardOperationsController extends Controller
{
    use ApiResponseTrait, ResolvesTenantContext;

    public function __construct(private readonly GiftCardOperationsInterface $operations) {}

    public function cases(GiftCardOperationsQuery $request): JsonResponse
    {
        return $this->successResponse($this->operations->cases($this->scope($request, $request->validated('tenantId')), $this->kind($request), $request->validated()));
    }

    public function showCase(GiftCardOperationsQuery $request, string $publicId): JsonResponse
    {
        return $this->successResponse($this->operations->case(
            $this->scope($request, $request->validated('tenantId')), $this->kind($request), $publicId, $this->actor($request),
        ));
    }

    public function command(GiftCardCaseCommandRequest $request, string $publicId, string $action): JsonResponse
    {
        return $this->successResponse($this->operations->command($this->scope($request), $this->kind($request), $publicId, $action,
            $this->actor($request), $request->validated()));
    }

    public function runs(GiftCardOperationsQuery $request): JsonResponse
    {
        return $this->successResponse($this->operations->runs($this->scope($request, $request->validated('tenantId')), $request->validated(), $this->actor($request)));
    }

    public function showRun(GiftCardOperationsQuery $request, string $publicId): JsonResponse
    {
        return $this->successResponse($this->operations->run($this->scope($request, $request->validated('tenantId')), $publicId, $request->validated()));
    }

    public function startRun(StartGiftCardRunRequest $request): JsonResponse
    {
        $tenantId = $this->scope($request, $request->validated('tenantId')) ?? abort(404);

        return $this->successResponse($this->operations->startRun($tenantId, $this->actor($request), $request->validated('idempotency_key')), '', 202);
    }

    public function exports(GiftCardOperationsQuery $request): JsonResponse
    {
        return $this->successResponse($this->operations->exports(
            $this->resolvedTenantId() ?? abort(404), (int) $this->actor($request)->getKey(), $request->validated(),
        ));
    }

    public function exportStatus(Request $request, string $publicId): JsonResponse
    {
        return $this->successResponse($this->operations->exportStatus($this->resolvedTenantId() ?? abort(404), (int) $this->actor($request)->getKey(), $publicId));
    }

    public function exportDownload(Request $request, string $publicId): StreamedResponse
    {
        return $this->operations->download($this->resolvedTenantId() ?? abort(404), (int) $this->actor($request)->getKey(), $publicId);
    }

    private function scope(Request $request, mixed $adminTenant = null): ?int
    {
        if ($request->route('gift_card_surface') === 'admin-api') {
            return $adminTenant === null ? null : (int) $adminTenant;
        }

        return $this->resolvedTenantId() ?? abort(404);
    }

    private function kind(Request $request): GiftCardCaseKind
    {
        return GiftCardCaseKind::from((int) $request->route('gift_card_case_kind'));
    }

    private function actor(Request $request): Model
    {
        return $request->user((string) $request->route('gift_card_surface')) ?? abort(401);
    }
}
