<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\FlashSale\App\Contracts\FlashSaleServiceInterface;
use Modules\FlashSale\App\Enums\FlashSaleStatus;
use Modules\FlashSale\App\Events\FlashSaleEnded;
use Modules\FlashSale\App\Events\FlashSaleStarted;
use Modules\FlashSale\App\Models\FlashSale;
use Modules\FlashSale\App\Repositories\FlashSaleRepository;
use Modules\Settings\App\Contracts\FeaturePolicyServiceInterface;

class FlashSaleService extends BaseService implements FlashSaleServiceInterface
{
    public function __construct(
        private readonly FlashSaleRepository $flashSaleRepository,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->flashSaleRepository;
    }

    /**
     * Create a flash sale. Tenant identity is never trusted from the
     * request body for scoped guards — it is stamped from the
     * authenticated user (defense-in-depth, matching Brand/Banner pattern).
     */
    public function createOne(array $data): Model
    {
        if (! $this->currentGuardIsAdmin()) {
            $data['tenant_id'] = $this->resolvedTenantId();
        }
        $tenantId = (int) ($data['tenant_id'] ?? 0);
        if ($tenantId < 1) {
            throw new Exception(__('basemodule::app.unauthenticated'));
        }

        return DB::transaction(function () use ($data, $tenantId): Model {
            app(FeaturePolicyServiceInterface::class)->assertAvailable($tenantId, 'tenant.flash-sales.create');

            return parent::createOne($data);
        });
    }

    /**
     * Update a flash sale. Tenant identity must never change after
     * creation for scoped guards (anti-takeover). Admin is allowed
     * to reassign tenant_id (cross-tenant management).
     */
    public function updateOne(array $data, int $id): bool
    {
        if (! $this->currentGuardIsAdmin()) {
            unset($data['tenant_id']);
        }

        $sale = $this->findOneById($id);
        $originalTenantId = (int) $sale->tenant_id;
        $tenantId = (int) ($data['tenant_id'] ?? $originalTenantId);

        return DB::transaction(function () use ($data, $id, $originalTenantId, $tenantId): bool {
            DB::table('tenants')->whereIn('id', [$originalTenantId, $tenantId])->orderBy('id')->lockForUpdate()->get();
            $sale = FlashSale::where('tenant_id', $originalTenantId)->whereKey($id)->lockForUpdate()->firstOrFail();
            $schedule = ['tenant_id', 'status', 'starts_at', 'ends_at'];
            $candidate = clone $sale;
            $candidate->fill(array_intersect_key($data, array_flip($schedule)));
            if ($this->expandsSchedule($sale, $candidate)) {
                app(FeaturePolicyServiceInterface::class)->assertAvailable($tenantId, 'tenant.flash-sales.create');
            }

            return parent::updateOne($data, $id);
        });
    }

    private function expandsSchedule(FlashSale $sale, FlashSale $candidate): bool
    {
        if (! $candidate->isActive() && (! $candidate->isDraft() || $candidate->starts_at === null)) {
            return false;
        }

        return $candidate->isDirty(['tenant_id', 'status'])
            || ($sale->isDraft() && $sale->starts_at === null)
            || ($sale->starts_at !== null && ($candidate->starts_at === null || $candidate->starts_at->lt($sale->starts_at)))
            || ($sale->ends_at !== null && ($candidate->ends_at === null || $candidate->ends_at->gt($sale->ends_at)));
    }

    /**
     * Determine whether the active guard is the platform admin (global, unscoped).
     */
    protected function currentGuardIsAdmin(): bool
    {
        return Auth::getDefaultDriver() === 'admin-api' || Auth::guard('admin-api')->check();
    }

    /**
     * Resolve the tenant_id from the authenticated user on a scoped guard.
     */
    protected function resolvedTenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }

    /** @throws Exception */
    public function activate(FlashSale $flashSale): FlashSale
    {
        $events = [];

        $flashSale = DB::transaction(function () use ($flashSale, &$events) {
            $tenantId = (int) $flashSale->tenant_id;
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();
            $row = FlashSale::where('tenant_id', $tenantId)->whereKey($flashSale->id)->lockForUpdate()->firstOrFail();

            if (! $row->isDraft() || ($row->ends_at !== null && ! $row->ends_at->isFuture())) {
                throw new Exception(__('flashsale::app.flash-sales.invalid-status-transition'));
            }

            app(FeaturePolicyServiceInterface::class)->assertAvailable($tenantId, 'tenant.flash-sales.create');
            $row->update(['status' => FlashSaleStatus::ACTIVE]);
            $events[] = new FlashSaleStarted($row->fresh());

            return $row->fresh();
        });

        // Dispatch lifecycle events only after commit
        foreach ($events as $event) {
            event($event);
        }

        return $flashSale;
    }

    /** @throws Exception */
    public function end(FlashSale $flashSale): FlashSale
    {
        $events = [];

        $flashSale = DB::transaction(function () use ($flashSale, &$events) {
            $row = FlashSale::where('id', $flashSale->id)->lockForUpdate()->first();

            if (! $row->isActive()) {
                throw new Exception(__('flashsale::app.flash-sales.invalid-status-transition'));
            }

            $row->update(['status' => FlashSaleStatus::ENDED]);
            $events[] = new FlashSaleEnded($row->fresh());

            return $row->fresh();
        });

        foreach ($events as $event) {
            event($event);
        }

        return $flashSale;
    }

    /** @throws Exception */
    public function cancel(FlashSale $flashSale): FlashSale
    {
        $events = [];

        $flashSale = DB::transaction(function () use ($flashSale, &$events) {
            $row = FlashSale::where('id', $flashSale->id)->lockForUpdate()->first();

            if (! $row->isDraft() && ! $row->isActive()) {
                throw new Exception(__('flashsale::app.flash-sales.invalid-status-transition'));
            }

            $wasActive = $row->isActive();
            $row->update(['status' => FlashSaleStatus::CANCELLED]);

            if ($wasActive) {
                $events[] = new FlashSaleEnded($row->fresh());
            }

            return $row->fresh();
        });

        foreach ($events as $event) {
            event($event);
        }

        return $flashSale;
    }

    public function activateScheduled(): void
    {
        FlashSale::where('status', FlashSaleStatus::DRAFT)
            ->whereNotNull('starts_at')
            ->where('starts_at', '<=', now())
            ->each(function (FlashSale $flashSale) {
                // Each row gets its own transaction so one contended row
                // cannot stall the batch. A row already transitioned by a
                // concurrent manual action is skipped (re-check under lock).
                try {
                    $events = [];

                    DB::transaction(function () use ($flashSale, &$events) {
                        $row = FlashSale::where('tenant_id', $flashSale->tenant_id)->whereKey($flashSale->id)->lockForUpdate()->first();
                        if ($row === null || ! $row->isDraft() || $row->starts_at === null || $row->starts_at->isFuture()) {
                            return;
                        }
                        if ($row->ends_at !== null && ! $row->ends_at->isFuture()) {
                            $row->update(['status' => FlashSaleStatus::ENDED]);

                            return;
                        }

                        $row->update(['status' => FlashSaleStatus::ACTIVE]);
                        $events[] = new FlashSaleStarted($row->fresh());
                    });

                    // Dispatch lifecycle events only after commit
                    foreach ($events as $event) {
                        event($event);
                    }
                } catch (\Throwable $e) {
                    // Log but continue processing remaining sales.
                    report($e);
                }
            });
    }

    public function endExpired(): void
    {
        FlashSale::where('status', FlashSaleStatus::ACTIVE)
            ->whereNotNull('ends_at')
            ->where('ends_at', '<=', now())
            ->each(function (FlashSale $flashSale) {
                try {
                    $events = [];

                    DB::transaction(function () use ($flashSale, &$events) {
                        $row = FlashSale::where('id', $flashSale->id)->lockForUpdate()->first();

                        if (! $row->isActive()) {
                            return; // Already ended/cancelled — skip
                        }

                        $row->update(['status' => FlashSaleStatus::ENDED]);
                        $events[] = new FlashSaleEnded($row->fresh());
                    });

                    foreach ($events as $event) {
                        event($event);
                    }
                } catch (\Throwable $e) {
                    report($e);
                }
            });
    }
}
