<?php

declare(strict_types=1);

namespace Modules\Settings\App\Contracts;

interface FeaturePolicyServiceInterface
{
    public function tenantAccess(int $tenantId, callable $allows): array;

    public function listPolicies(int $tenantId): array;

    public function updateDefault(int $tenantId, string $key, bool $masterEnabled, bool $defaultEnabled, int $revision, string $reason): array;

    public function listSubjects(int $tenantId, string $key, string $search): array;

    public function updateSubject(int $tenantId, string $key, int $subjectId, ?bool $enabled, int $revision, string $reason): array;

    /** @return list<array{key: string, available: bool, reason: string}> */
    public function vendorAccess(int $tenantId, int $vendorId, bool $canRespondToReviews): array;

    /** @return list<array{key: string, available: bool, reason: string}> */
    public function customerAccess(int $tenantId, int $userId): array;

    public function assertAvailable(int $tenantId, string $key, ?int $subjectId = null): void;
}
