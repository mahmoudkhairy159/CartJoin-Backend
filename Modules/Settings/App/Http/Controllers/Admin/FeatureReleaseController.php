<?php

declare(strict_types=1);

namespace Modules\Settings\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Modules\Settings\App\Contracts\FeatureReleaseServiceInterface;
use Modules\Settings\App\Contracts\SettingRevisionReadInterface;
use Modules\Settings\App\Http\Requests\Admin\Settings\FeatureReleaseRequest;
use Modules\Settings\App\Services\FeatureReleaseService;
use Modules\Settings\App\Services\SettingRevisions;
use Modules\Settings\App\Support\FlashSaleRelease;

final class FeatureReleaseController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly FeatureReleaseServiceInterface $releases, private readonly SettingRevisionReadInterface $revisions)
    {
        $this->middleware(['auth:admin-api', 'permission:settings.feature-flags.show'])->only(['index', 'show', 'preview', 'history']);
        $this->middleware(['auth:admin-api', 'permission:settings.feature-flags.manage'])->only(['update', 'restore']);
    }

    public function index(): JsonResponse
    {
        return $this->read(fn () => $this->successResponse([$this->releases->detail()]));
    }

    public function show(string $key): JsonResponse
    {
        $this->assertKey($key);

        return $this->read(fn () => $this->successResponse($this->releases->detail()));
    }

    public function preview(FeatureReleaseRequest $request, string $key): JsonResponse
    {
        $this->assertKey($key);
        $values = $request->validated();

        return $this->read(fn () => $this->successResponse($this->releases->preview((int) $values['tenant_id'], $values['candidate'] ?? null)));
    }

    public function update(FeatureReleaseRequest $request, string $key): JsonResponse
    {
        $this->assertKey($key);
        $values = $request->validated();
        try {
            $this->releases->save($values, $values['reason'], (int) SettingRevisions::expected($request, required: true));
        } catch (ValidationException $exception) {
            return $this->errorResponse($exception->errors(), __('basemodule::app.validation-error-message'), 422);
        }

        return $this->show($key);
    }

    public function history(string $key): JsonResponse
    {
        $this->assertKey($key);

        return $this->read(fn () => $this->successResponse($this->revisions->history(FeatureReleaseService::REVISION_GROUP, null)));
    }

    public function restore(FeatureReleaseRequest $request, string $key, int $entry): JsonResponse
    {
        $this->assertKey($key);
        $this->releases->restore($entry, $request->validated('reason'), (int) SettingRevisions::expected($request, required: true));

        return $this->show($key);
    }

    private function read(callable $response): JsonResponse
    {
        return $this->revisions->read(FeatureReleaseService::REVISION_GROUP, null, $response)->header('Cache-Control', 'private, no-store');
    }

    private function assertKey(string $key): void
    {
        abort_unless($key === FlashSaleRelease::KEY, 404);
    }
}
