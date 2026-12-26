<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Controllers;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Http\JsonResponse;
use Modules\Subscription\App\Contracts\SubscriptionCapacityPacksInterface;
use Modules\Subscription\App\Http\Requests\CapacityPackRequest;

final class CapacityPackController extends BillingController
{
    public function __construct(private readonly SubscriptionCapacityPacksInterface $packs)
    {
        $this->middleware(['auth:admin-api', 'permission:subscriptions.manage'])->only('create');
        $this->middleware(['auth:tenant-api', 'tenantPermission:subscriptions.show'])->only('dashboard');
        $this->middleware(['auth:tenant-api', 'tenantPermission:subscriptions.manage'])->only('update');
    }

    public function catalog(): JsonResponse
    {
        return $this->execute(fn () => $this->packs->offers());
    }

    public function dashboard(TenantContextInterface $context): JsonResponse
    {
        return $this->execute(fn () => $this->packs->dashboard($context->id() ?? abort(404)))
            ->header('Cache-Control', 'private, no-store');
    }

    public function create(CapacityPackRequest $request): JsonResponse
    {
        return $this->execute(fn () => $this->packs->create($request->validated()), 201);
    }

    public function update(CapacityPackRequest $request, TenantContextInterface $context): JsonResponse
    {
        return $this->execute(fn () => $this->packs->update($context->id() ?? abort(404), $request->validated('pack_ids')));
    }
}
