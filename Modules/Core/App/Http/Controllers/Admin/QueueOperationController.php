<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\Core\App\Contracts\QueueOperationServiceInterface;
use Modules\Core\App\Enums\QueueOperationStatus;
use Modules\Core\App\Http\Requests\Admin\ListQueueOperationsRequest;

final class QueueOperationController extends Controller
{
    use ApiResponseTrait;

    public function __invoke(ListQueueOperationsRequest $request, QueueOperationServiceInterface $operations): JsonResponse
    {
        $status = QueueOperationStatus::tryFromWire($request->validated('status'));

        return $this->successResponse($operations->list($request->validated('queue'), $status))->header('Cache-Control', 'private, no-store');
    }
}
