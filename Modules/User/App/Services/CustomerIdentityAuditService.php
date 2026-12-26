<?php

declare(strict_types=1);

namespace Modules\User\App\Services;

use Modules\User\App\Contracts\CustomerIdentityAuditRepositoryInterface;
use Modules\User\App\Contracts\CustomerIdentityAuditServiceInterface;

final readonly class CustomerIdentityAuditService implements CustomerIdentityAuditServiceInterface
{
    public function __construct(private CustomerIdentityAuditRepositoryInterface $repository) {}

    public function audit(): array
    {
        $summary = $this->repository->summarize();

        return [
            'schema_version' => 1,
            'read_only' => true,
            'audit_completed' => true,
            'scope' => 'all_customer_identities_including_inactive_and_deleted',
            'summary' => $summary,
            'identity_data_ready' => $summary['collision_groups'] === 0
                && $summary['phone_rows_requiring_normalization'] === 0
                && $summary['accounts_without_login_identity'] === 0,
            // Clean data alone cannot establish authorization or migration safety.
            'authorization_cutover_ready' => false,
            'authorization_assessment' => 'not_assessed_by_data_audit',
            'checklist_semantics' => 'Required verification checklist; not a runtime feature-status or detected-gap report.',
            'cutover_requirements' => [
                'Review collisions through verified ownership; never auto-merge credentials, purchases or balances.',
                'Audit every users.tenant_id consumer and separate signup attribution from active commerce context.',
                'Make signup attribution nullable and remove origin-tenant deletion cascades in a reviewed migration.',
                'Migrate global uniqueness and legacy ID mappings with reconciliation and rollback evidence.',
                'Bind customer sessions to the resolved storefront and verify recovery, refresh and social login.',
                'Replace tenant account-wide mutations with tenant relationship management.',
                'Verify all dashboard contracts and private order, address, wallet, group and export boundaries.',
            ],
        ];
    }
}
