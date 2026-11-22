<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\FlashSale\App\Contracts\FlashSaleServiceInterface;
use Modules\FlashSale\App\Enums\FlashSaleStatus;
use Modules\FlashSale\App\Events\FlashSaleEnded;
use Modules\FlashSale\App\Events\FlashSaleStarted;
use Modules\FlashSale\App\Models\FlashSale;
use Modules\FlashSale\App\Models\FlashSaleProposal;
use Modules\FlashSale\App\Repositories\FlashSaleRepository;
use Modules\Settings\App\Contracts\FeaturePolicyServiceInterface;
use Modules\Settings\App\Contracts\FeatureReleaseServiceInterface;
use Modules\Settings\App\Contracts\TenantSettingServiceInterface;

class FlashSaleService extends BaseService implements FlashSaleServiceInterface
{
    public function __construct(private readonly FlashSaleRepository $flashSaleRepository) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->flashSaleRepository;
    }

    public function createOne(array $data): Model
    {
        $tenantId = app(TenantContextInterface::class)->id();
        abort_if($tenantId === null, 404);
        $data = $this->scheduleInput($data);
        $hasWindow = isset($data['starts_at'], $data['ends_at']);
        $publish = (bool) ($data['publish'] ?? $hasWindow);
        unset($data['publish'], $data['tenant_id'], $data['status'], $data['published_at'], $data['archived_at']);
        if ($publish && ! Auth::guard('tenant-api')->user()?->hasPermission('flash-sales.activate')) {
            throw new AuthorizationException;
        }
        $this->validateWindow($data['starts_at'] ?? null, $data['ends_at'] ?? null, $publish);

        return DB::transaction(function () use ($data, $tenantId, $publish): Model {
            $this->lockTenant($tenantId);
            app(FeaturePolicyServiceInterface::class)->assertAvailable($tenantId, 'tenant.flash-sales.create');
            if ($publish) {
                app(FeatureReleaseServiceInterface::class)->assertAvailable($tenantId);
            }
            $data = $this->withSlugs($tenantId, $data);

            return parent::createOne($data + [
                'tenant_id' => $tenantId,
                'published_at' => $publish ? now() : null,
            ]);
        }, 3);
    }

    public function updateOne(array $data, int $id): bool
    {
        $data = $this->scheduleInput($data);
        unset($data['tenant_id'], $data['status'], $data['published_at'], $data['archived_at']);
        $sale = $this->findOneById($id);

        return DB::transaction(function () use ($data, $sale, $id): bool {
            $locked = $this->lockSale($sale);
            if ($locked->archived_at !== null) {
                $this->invalidTransition();
            }

            $candidate = clone $locked;
            $candidate->fill(array_intersect_key($data, array_flip(['starts_at', 'ends_at', 'allows_stacking', 'accepts_vendor_proposals'])));
            $extendsWindow = false;
            if ($candidate->isDirty(['starts_at', 'ends_at'])) {
                $this->validateWindow($candidate->starts_at, $candidate->ends_at, $locked->published_at !== null);
                if (in_array($locked->phase(), ['ended', 'cancelled'], true)) {
                    $this->invalidTransition();
                }
                if ($locked->published_at !== null) {
                    $extendsWindow = $candidate->starts_at < $locked->starts_at || $candidate->ends_at > $locked->ends_at;
                    $this->assertNoOverlap($candidate);
                }
            }

            if ($locked->published_at !== null && ($extendsWindow
                || ($candidate->allows_stacking && $candidate->isDirty('allows_stacking'))
                || ($candidate->accepts_vendor_proposals && $candidate->isDirty('accepts_vendor_proposals')))) {
                app(FeaturePolicyServiceInterface::class)->assertAvailable((int) $locked->tenant_id, 'tenant.flash-sales.create');
                app(FeatureReleaseServiceInterface::class)->assertAvailable((int) $locked->tenant_id);
            }

            if ($candidate->isDirty(['allows_stacking']) && $locked->products()->whereNotNull('vendor_proposal_id')->whereNull('archived_at')->exists()) {
                throw ValidationException::withMessages(['allows_stacking' => __('flashsale::app.flash-sales.vendor-terms-locked')]);
            }

            return parent::updateOne($this->withSlugs((int) $locked->tenant_id, $data, $locked), $id);
        }, 3);
    }

    public function deleteOne(int $id): bool
    {
        $sale = $this->findOneById($id);

        return DB::transaction(function () use ($sale): bool {
            $locked = $this->lockSale($sale);
            if ($locked->isDraft() && $locked->published_at === null
                && ! $locked->products()->where('sold_count', '>', 0)->exists()
                && ! FlashSaleProposal::query()->where('tenant_id', $locked->tenant_id)->where('flash_sale_id', $locked->id)->exists()) {
                return parent::deleteOne((int) $locked->id);
            }
            if ($locked->archived_at !== null) {
                return true;
            }

            $wasLive = $locked->phase() === 'active';
            $locked->update(['archived_at' => now()]);
            if ($wasLive) {
                $this->eventAfterCommit(new FlashSaleEnded($locked));
            }

            return true;
        }, 3);
    }

    public function activate(FlashSale $flashSale): FlashSale
    {
        return DB::transaction(function () use ($flashSale): FlashSale {
            $row = $this->lockSale($flashSale);
            if (! $row->isDraft() || $row->archived_at !== null || $row->published_at !== null) {
                $this->invalidTransition();
            }

            $this->validateWindow($row->starts_at, $row->ends_at, true);
            $this->assertNoOverlap($row);
            app(FeaturePolicyServiceInterface::class)->assertAvailable((int) $row->tenant_id, 'tenant.flash-sales.create');
            app(FeatureReleaseServiceInterface::class)->assertAvailable((int) $row->tenant_id);
            $at = now();
            $row->update([
                'published_at' => $at,
                'status' => $row->starts_at <= $at ? FlashSaleStatus::ACTIVE : FlashSaleStatus::DRAFT,
            ]);
            if ($row->isActive()) {
                $this->eventAfterCommit(new FlashSaleStarted($row));
            }

            return $row;
        }, 3);
    }

    public function end(FlashSale $flashSale): FlashSale
    {
        return $this->finish($flashSale, FlashSaleStatus::ENDED);
    }

    public function cancel(FlashSale $flashSale): FlashSale
    {
        return $this->finish($flashSale, FlashSaleStatus::CANCELLED);
    }

    public function moderate(int $id, string $action, string $reason): FlashSale
    {
        $sale = $this->findOneById($id);

        return $this->finish(
            $sale,
            $action === 'end' ? FlashSaleStatus::ENDED : FlashSaleStatus::CANCELLED,
            $reason,
        );
    }

    public function scheduleTimezone(): string
    {
        $tenantId = app(TenantContextInterface::class)->id();
        abort_if($tenantId === null, 404);
        $timezone = app(TenantSettingServiceInterface::class)->findByTenantId($tenantId)?->timezone;

        return in_array($timezone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true) ? $timezone : 'UTC';
    }

    public function activateScheduled(): void
    {
        FlashSale::query()->published()
            ->where('status', FlashSaleStatus::DRAFT)
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>', now())
            ->eachById(fn (FlashSale $sale) => $this->recordScheduledPhase($sale, FlashSaleStatus::ACTIVE));
    }

    public function endExpired(): void
    {
        FlashSale::query()->published()
            ->where('ends_at', '<=', now())
            ->eachById(fn (FlashSale $sale) => $this->recordScheduledPhase($sale, FlashSaleStatus::ENDED));
    }

    private function recordScheduledPhase(FlashSale $sale, FlashSaleStatus $target): void
    {
        try {
            DB::transaction(function () use ($sale, $target): void {
                $row = $this->lockSale($sale);
                $phase = $row->phase();
                if ($target === FlashSaleStatus::ACTIVE && $row->isDraft() && $phase === 'active') {
                    $row->update(['status' => $target]);
                    $this->eventAfterCommit(new FlashSaleStarted($row));
                } elseif ($target === FlashSaleStatus::ENDED && ($row->isActive() || $row->isDraft()) && $phase === 'ended') {
                    $wasActive = $row->isActive();
                    $row->update(['status' => $target]);
                    if ($wasActive) {
                        $this->eventAfterCommit(new FlashSaleEnded($row));
                    }
                }
            }, 3);
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    private function finish(FlashSale $sale, FlashSaleStatus $target, ?string $reason = null): FlashSale
    {
        return DB::transaction(function () use ($sale, $target, $reason): FlashSale {
            $row = $this->lockSale($sale);
            $before = $row->phase();
            $endable = $reason !== null
                ? in_array($before, ['active', 'scheduled'], true)
                : $before === 'active';
            if ($target === FlashSaleStatus::ENDED ? ! $endable : ! in_array($before, ['draft', 'scheduled', 'active'], true)) {
                $this->invalidTransition();
            }

            $row->update(['status' => $target]);
            if ($before === 'active') {
                $this->eventAfterCommit(new FlashSaleEnded($row));
            }
            if ($reason !== null) {
                $actor = Auth::guard('admin-api')->user();
                $details = [
                    'tenant_id' => $row->tenant_id,
                    'from' => $before,
                    'to' => $row->phase(),
                    'reason' => $reason,
                ];
                DB::afterCommit(static fn () => app(AuditLogServiceInterface::class)->record('flash_sale.moderated', $row, $details, $actor));
            }

            return $row;
        }, 3);
    }

    private function validateWindow(?\DateTimeInterface $start, ?\DateTimeInterface $end, bool $publish): void
    {
        if ($start !== null && $end !== null && $end <= $start) {
            throw ValidationException::withMessages(['ends_at' => __('validation.after', ['attribute' => 'ends_at', 'date' => 'starts_at'])]);
        }
        if ($publish && ($start === null || $end === null || $end <= now())) {
            throw ValidationException::withMessages(['ends_at' => __('flashsale::app.flash-sales.invalid-window')]);
        }
    }

    private function assertNoOverlap(FlashSale $sale): void
    {
        $variants = $sale->products()->where('tenant_id', $sale->tenant_id)->where('is_active', 1)
            ->whereNull('archived_at')->pluck('variant_id')->all();
        $variant = $this->flashSaleRepository->overlappingVariant($sale, $variants);
        if ($variant !== null) {
            throw ValidationException::withMessages(['starts_at' => __('flashsale::app.flash-sales.overlap', ['variant' => $variant])]);
        }
    }

    private function scheduleInput(array $data): array
    {
        foreach (['starts_at', 'ends_at'] as $field) {
            if (isset($data[$field])) {
                $data[$field] = CarbonImmutable::parse($data[$field], 'UTC')->utc();
            }
        }

        return $data;
    }

    private function withSlugs(int $tenantId, array $data, ?FlashSale $sale = null): array
    {
        foreach (core()->getSupportedLanguagesKeys() as $locale) {
            if (! isset($data[$locale])) {
                continue;
            }
            if (filled($data[$locale]['slug'] ?? null)) {
                $slug = Str::slug($data[$locale]['slug']);
                if ($slug === '' || in_array($slug, ['active', 'upcoming'], true) || $this->flashSaleRepository->slugExists($tenantId, $locale, $slug, $sale?->id)) {
                    throw ValidationException::withMessages([$locale.'.slug' => __('validation.unique', ['attribute' => 'slug'])]);
                }
                $data[$locale]['slug'] = $slug;

                continue;
            }
            unset($data[$locale]['slug']);
            if ($sale?->translate($locale) || ! isset($data[$locale]['name'])) {
                continue;
            }
            $base = Str::limit(Str::slug($data[$locale]['name']) ?: 'flash-sale', 220, '');
            if (in_array($base, ['active', 'upcoming'], true)) {
                $base = 'flash-sale-'.$base;
            }
            $slug = $base;
            for ($suffix = 2; $this->flashSaleRepository->slugExists($tenantId, $locale, $slug, null); $suffix++) {
                $slug = $base.'-'.$suffix;
            }
            $data[$locale]['slug'] = $slug;
        }

        return $data;
    }

    private function lockSale(FlashSale $sale): FlashSale
    {
        $this->lockTenant((int) $sale->tenant_id);

        return FlashSale::query()->where('tenant_id', $sale->tenant_id)->whereKey($sale->id)->lockForUpdate()->firstOrFail();
    }

    private function lockTenant(int $tenantId): void
    {
        DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();
    }

    private function invalidTransition(): never
    {
        throw ValidationException::withMessages(['status' => __('flashsale::app.flash-sales.invalid-status-transition')]);
    }

    private function eventAfterCommit(FlashSaleStarted|FlashSaleEnded $event): void
    {
        DB::afterCommit(static fn () => event($event));
    }
}
