<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Controllers\User;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Auth\App\Contracts\User\CustomerSocialLinkInterface;
use Modules\Auth\App\Http\Requests\User\CloseAccountRequest;
use Modules\Auth\App\Http\Requests\User\ConfirmSocialLinkRequest;
use Modules\Auth\App\Http\Requests\User\ReceiveSocialLinkRequest;

final readonly class CustomerSocialLinkController
{
    use ApiResponseTrait;

    public function __construct(private CustomerSocialLinkInterface $links) {}

    public function show(Request $request): JsonResponse
    {
        return $this->successResponse($this->links->status($request->user('user-api')))->header('Cache-Control', 'no-store');
    }

    public function start(CloseAccountRequest $request): JsonResponse
    {
        return $this->successResponse($this->links->start(
            $request->user('user-api'), $request->validated('current_password'),
        ))->header('Cache-Control', 'no-store');
    }

    public function receive(ReceiveSocialLinkRequest $request): Response
    {
        $this->links->receive($request->validated('state'), $request->validated('code'));

        return response('Google account verified. Return to CartJoin to confirm the link.', 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'no-store',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    public function confirm(ConfirmSocialLinkRequest $request): JsonResponse
    {
        $this->links->confirm($request->user('user-api'), $request->validated('state'));

        return $this->successResponse([]);
    }

    public function unlink(CloseAccountRequest $request): JsonResponse
    {
        $this->links->unlink($request->user('user-api'), $request->validated('current_password'));

        return $this->successResponse([]);
    }
}
