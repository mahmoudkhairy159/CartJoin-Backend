<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Faqs\App\Contracts\FaqServiceInterface;
use Modules\Faqs\App\Http\Requests\SaveFaqHelpfulnessRequest;
use Modules\Faqs\App\Http\Requests\User\ListFaqsRequest;
use Modules\Faqs\App\resources\User\Faq\FaqCollection;
use Modules\Faqs\App\resources\User\Faq\FaqResource;

class FaqController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(
        protected FaqServiceInterface $faqService
    ) {
        $this->guard = 'user-api';

        Auth::setDefaultDriver($this->guard);
        // No auth middleware — storefront browsing is public (guests allowed),
        // matching the Storefront module's contract. The guard stays the
        // default driver so authenticated calls still resolve their tenant.
    }

    /**
     * Resolve the customer's tenant_id from the active guard.
     */
    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    public function index(ListFaqsRequest $request): JsonResponse
    {
        try {
            $data = $this->faqService->publicList(
                $this->resolvedTenantId(),
                [
                    'faqCategoryId' => (int) $request->validated('category_id') ?: null,
                    'localizedSearch' => $request->validated('search'),
                ],
                (int) $request->validated('per_page', config('app.pagination.per_page')),
            );

            return $this->successResponse(new FaqCollection($data));
        } catch (TenantContextMissing $e) {
            throw $e;
        } catch (\Exception $e) {
            report($e);

            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $tenantId = $this->resolvedTenantId();
            $faq = $this->faqService->publicDetail($id, $tenantId);

            return $this->successResponse([
                ...(new FaqResource($faq))->resolve($request),
                ...$this->faqService->helpfulness($faq, $this->viewerHash($request, $tenantId)),
            ])->header('Cache-Control', 'private, no-store');
        } catch (TenantContextMissing $e) {
            throw $e;
        } catch (ModelNotFoundException) {
            return $this->errorResponse([], __('faqs::app.faqs.not-found'), 404);
        } catch (\Exception $e) {
            report($e);

            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function saveHelpfulness(SaveFaqHelpfulnessRequest $request, int $id): JsonResponse
    {
        $tenantId = $this->resolvedTenantId();
        $viewer = $this->viewerHash($request, $tenantId);
        if ($viewer === null) {
            return $this->errorResponse([], __('faqs::app.helpfulness.session-required'), 422);
        }

        try {
            return $this->successResponse($this->faqService->saveHelpfulness($id, $tenantId, $viewer, (bool) $request->validated('helpful')))
                ->header('Cache-Control', 'private, no-store');
        } catch (ModelNotFoundException) {
            return $this->errorResponse([], __('faqs::app.faqs.not-found'), 404);
        }
    }

    private function viewerHash(Request $request, int $tenantId): ?string
    {
        $userId = Auth::guard($this->guard)->id();
        $sessionId = $request->header('X-Session-Id');
        if ($userId === null && (! is_string($sessionId) || ! preg_match('/\A[A-Za-z0-9_-]{8,128}\z/', $sessionId))) {
            return null;
        }

        $identity = $userId === null ? 'guest:'.$sessionId : 'user:'.$userId;

        return hash_hmac('sha256', $tenantId.':'.$identity, (string) config('app.key'));
    }
}
