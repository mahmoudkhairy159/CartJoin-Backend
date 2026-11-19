<?php

declare(strict_types=1);

namespace Modules\Reports\App\Services\Generators;

use Carbon\CarbonImmutable;
use Modules\Core\App\DTOs\RetainedEvidenceBatch;
use Modules\Order\App\Contracts\MerchantLifecycleCommerceReadInterface;
use Modules\Product\App\Contracts\MerchantLifecycleOfferReadInterface;
use Modules\Reports\App\Contracts\MerchantLifecycleAggregateInterface;
use Modules\Reports\App\Support\MerchantLifecycleAccumulator;
use Modules\SettlementPayout\App\Contracts\MerchantLifecycleStatementReadInterface;
use Modules\Subscription\App\Contracts\MerchantApplicationLifecycleReadInterface;
use Modules\Subscription\App\Contracts\MerchantBillingLifecycleReadInterface;
use Modules\Tenant\App\Contracts\MerchantLifecycleReadInterface;
use Modules\Vendor\App\Contracts\MerchantWorkspaceLifecycleReadInterface;

final readonly class MerchantLifecycleGenerator implements MerchantLifecycleAggregateInterface
{
    public function __construct(private MerchantLifecycleReadInterface $businesses, private MerchantWorkspaceLifecycleReadInterface $workspaces,
        private MerchantApplicationLifecycleReadInterface $applications, private MerchantBillingLifecycleReadInterface $billing,
        private MerchantLifecycleOfferReadInterface $offers, private MerchantLifecycleCommerceReadInterface $commerce,
        private MerchantLifecycleStatementReadInterface $statements) {}

    public function generateAt(?int $tenantId, ?int $vendorId, string $periodStart, string $periodEnd, string $asOf): array
    {
        $from = CarbonImmutable::parse($periodStart, 'UTC')->startOfDay();
        $to = CarbonImmutable::parse($periodEnd, 'UTC')->addDay()->startOfDay();
        $cutoff = CarbonImmutable::parse($asOf, 'UTC');
        if ($vendorId !== null && $tenantId === null) {
            throw new \DomainException('Workspace requires tenant scope.');
        }
        $result = new MerchantLifecycleAccumulator($vendorId !== null, $cutoff);
        if ($vendorId === null) {
            $this->pages(fn ($cursor) => $this->businesses->inceptionsBatch($tenantId, $from, $to, $cutoff, $cursor), 'businesses', $result,
                function (array $row) use ($result, $from, $to, $tenantId, $cutoff): void {
                    $this->scope($row, $tenantId, null, $from, $to);
                    $this->merchant($result, 'businesses', $row, $cutoff);
                });
            $this->pages(fn ($cursor) => $this->applications->applicationsBatch($tenantId, $from, $to, $cutoff, $cursor), 'applications', $result,
                function (array $row) use ($result, $from, $to, $tenantId): void {
                    $this->scope($row, $tenantId, null, $from, $to, true);
                    $result->application($row);
                });
            $this->pages(fn ($cursor) => $this->billing->episodesBatch($tenantId, $from, $to, $cutoff, $cursor), 'billing_episodes', $result,
                function (array $row) use ($result, $from, $to, $tenantId): void {
                    $this->scope($row, $tenantId, null, $from, $to);
                    $result->episode($row);
                });
            $this->pages(fn ($cursor) => $this->billing->eventsBatch($tenantId, $from, $to, $cutoff, $cursor), 'billing_events', $result,
                function (array $row) use ($result, $from, $to, $tenantId): void {
                    $this->scope($row, $tenantId, null, $from, $to);
                    $result->billingEvent($row);
                });
        }
        $this->pages(fn ($cursor) => $this->workspaces->approvalsBatch($tenantId, $vendorId, $from, $to, $cutoff, $cursor), 'workspaces', $result,
            function (array $row) use ($result, $from, $to, $tenantId, $vendorId, $cutoff): void {
                $this->scope($row, $tenantId, $vendorId, $from, $to);
                $this->merchant($result, 'workspaces', $row, $cutoff);
            });

        return $result->result();
    }

    private function pages(callable $read, string $source, MerchantLifecycleAccumulator $result, callable $consume): void
    {
        $cursor = 0;
        do {
            $batch = $read($cursor);
            if (! $batch instanceof RetainedEvidenceBatch || count($batch->items) > 200
                || ($batch->has_more && $batch->next_cursor <= $cursor)) {
                throw new \DomainException('Invalid retained lifecycle page.');
            }
            if ($cursor !== 0 && $batch->coverage !== []) {
                throw new \DomainException('Lifecycle coverage totals must occur on first page only.');
            }
            $result->coverage($source, $batch->coverage);
            foreach ($batch->items as $row) {
                $consume($row);
            }
            $cursor = $batch->next_cursor;
        } while ($batch->has_more);
    }

    private function scope(array $row, ?int $tenantId, ?int $vendorId, CarbonImmutable $from, CarbonImmutable $to, bool $unboundApplication = false): void
    {
        if ((! $unboundApplication && (! is_int($row['tenant_id'] ?? null) || $row['tenant_id'] < 1))
            || ($tenantId !== null && ($row['tenant_id'] ?? null) !== $tenantId)
            || ($vendorId !== null && ($row['vendor_id'] ?? null) !== $vendorId)) {
            throw new \DomainException('Lifecycle owner source escaped scope.');
        }
        if (isset($row['occurred_at'])) {
            $time = CarbonImmutable::parse($row['occurred_at'], 'UTC');
            if ($time->lt($from) || $time->gte($to)) {
                throw new \DomainException('Lifecycle population source escaped selected window.');
            }
        }
    }

    private function merchant(MerchantLifecycleAccumulator $result, string $population, array $row, CarbonImmutable $cutoff): void
    {
        if (($row['scope_unavailable'] ?? false) === true) {
            $row['coverage']['complete'] = false;
            $result->merchant($population, $row, [], [], false);

            return;
        }
        if (($row['is_test'] ?? false) === true || ($row['provenance_known'] ?? false) !== true || ! isset($row['occurred_at'])) {
            $result->merchant($population, $row, [], [], false);

            return;
        }
        $inception = CarbonImmutable::parse($row['occurred_at'], 'UTC');
        $vendor = $population === 'workspaces' ? (int) $row['vendor_id'] : null;
        $offer = $this->offers->forMerchant($row['tenant_id'], $vendor, $inception, $cutoff);
        $commerce = $this->commerce->forMerchant($row['tenant_id'], $vendor, $inception, $cutoff);
        $facts = $commerce['milestones'];
        $facts['eligible_offer'] = $offer['eligible_offer'];
        $result->coverage('offers', $offer['coverage']);
        $result->coverage('commerce', $commerce['coverage']);
        if ($population === 'businesses') {
            $access = $row['owner_access'];
            // Tenant's boolean finite receipt is adapted explicitly; commerce ports use state enums.
            $facts['owner_access'] = ['state' => $access['observed'] ? 'observed' : (($row['coverage']['complete'] ?? false) ? 'not_observed' : 'unknown'),
                'occurred_at' => $access['occurred_at'], 'recorded_at' => $access['recorded_at'], 'first_proven' => $access['first_proven'],
                'coverage_complete' => ($row['coverage']['complete'] ?? false) === true];
            $facts['reconciled_statement'] = $this->notApplicable();
        } else {
            $facts['owner_access'] = $this->notApplicable();
            $statement = $this->statements->forMerchant($row['tenant_id'], $vendor, $inception, $cutoff);
            $facts['reconciled_statement'] = $statement['reconciled_statement'];
            $result->coverage('statements', $statement['coverage']);
        }
        foreach ($facts as $fact) {
            if (! array_key_exists('state', $fact)) {
                throw new \DomainException('Lifecycle milestone port must provide explicit state.');
            }
        }
        $activity = $commerce['activity_months'];
        foreach ($activity as $month) {
            if (! is_string($month) || ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $month)
                || $month < $inception->format('Y-m') || $month > $cutoff->format('Y-m')) {
                throw new \DomainException('Invalid commercial activity month.');
            }
        }
        $result->merchant($population, $row, $facts, $activity, ($commerce['coverage']['activity_complete'] ?? $commerce['coverage']['complete'] ?? false) === true);
    }

    private function notApplicable(): array
    {
        return ['state' => 'not_applicable', 'occurred_at' => null, 'recorded_at' => null, 'first_proven' => false, 'coverage_complete' => true];
    }
}
