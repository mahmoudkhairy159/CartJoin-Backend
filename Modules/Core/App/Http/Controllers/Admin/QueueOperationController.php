<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Core\App\Contracts\QueueOperationServiceInterface;
use Modules\Core\App\Enums\QueueOperationStatus;

final class QueueOperationController extends Controller
{
    use ApiResponseTrait;

    public function __invoke(Request $request, QueueOperationServiceInterface $operations): JsonResponse
    {
        $queue = $request->query('queue');
        $state = $request->query('status');
        $status = QueueOperationStatus::tryFromWire($state);
        abort_if($state !== null && $status === null, 422);
        abort_if($queue !== null && (! is_string($queue) || ! preg_match('/\\A[A-Za-z0-9._:-]{1,128}\\z/D', $queue)), 422);

        return $this->successResponse($operations->list($queue, $status))->header('Cache-Control', 'private, no-store');
    }
}
