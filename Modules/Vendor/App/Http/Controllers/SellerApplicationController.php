<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Controllers;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Modules\Vendor\App\Services\SellerApplications;

final class SellerApplicationController
{
    use ApiResponseTrait;

    public function __construct(private readonly SellerApplications $applications) {}

    public function submit(Request $request): JsonResponse
    {
        $this->applications->submit($request->validate([
            'email' => ['required', 'email', 'max:254'],
            'phone' => ['required', 'regex:/^\+[1-9][0-9]{9,14}$/'],
            'owner_name' => ['required', 'string', 'min:2', 'max:120'],
            'name_en' => ['required', 'string', 'min:2', 'max:160'],
            'name_ar' => ['required', 'string', 'min:2', 'max:160'],
        ]));

        return $this->successResponse(null, '', 202);
    }

    public function verify(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:254'],
            'code' => ['required', 'string', 'size:48'],
            'password' => ['required', 'confirmed', 'max:72', Password::min(12)->mixedCase()->numbers()->symbols()]]);
        $this->applications->verify($data['email'], $data['code'], $data['password']);

        return $this->successResponse(null);
    }

    public function index(): JsonResponse
    {
        return $this->successResponse($this->applications->pending());
    }

    public function review(Request $request, string $reference): JsonResponse
    {
        $data = $request->validate(['approve' => ['required', 'boolean']]);
        $this->applications->review($reference, (bool) $data['approve']);

        return $this->successResponse(null);
    }
}
