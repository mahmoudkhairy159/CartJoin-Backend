<?php

declare(strict_types=1);

namespace Modules\Notification\App\Http\Controllers;

use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Modules\Notification\App\Contracts\NotificationPushEndpointInterface;
use Modules\Notification\App\Http\Requests\RemovePushEndpointRequest;

final class PushEndpointController
{
    use ApiResponseTrait;

    public function destroy(RemovePushEndpointRequest $request, NotificationPushEndpointInterface $endpoints): JsonResponse
    {
        $actor = $request->user($request->route('push_guard'));
        abort_unless($actor instanceof Model, 401);
        $endpoints->unregister($actor, $request->validated('token'));

        return $this->successResponse([]);
    }
}
