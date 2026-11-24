<?php

declare(strict_types=1);

namespace Modules\Settings\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\Admin\App\Models\Admin;
use Modules\Settings\App\Contracts\FeatureReleaseOperationsInterface;
use Modules\Settings\App\Http\Requests\Admin\Settings\PublishFeatureReleaseNoticeRequest;
use Modules\Settings\App\Services\SettingRevisions;

final class FeatureReleaseOperationsController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly FeatureReleaseOperationsInterface $operations) {}

    public function health(string $key): JsonResponse
    {
        $operator = auth('admin-api')->user();
        abort_unless($operator instanceof Admin && (
            $operator->hasPermission('settings.feature-releases.show')
            || $operator->hasPermission('settings.feature-flags.show')
            || $operator->hasPermission('settings.feature-releases.approve')
            || $operator->hasPermission('settings.feature-releases.emergency')
        ), 403);

        return $this->successResponse($this->operations->health($key))->header('Cache-Control', 'private, no-store');
    }

    public function publish(PublishFeatureReleaseNoticeRequest $request, string $key): JsonResponse
    {
        $data = $this->operations->queueNotice(
            $key,
            (int) SettingRevisions::expected($request, required: true),
            (int) auth('admin-api')->id(),
            $request->validated(),
        );

        return $this->successResponse($data, statusCode: 202)->header('Cache-Control', 'private, no-store');
    }
}
