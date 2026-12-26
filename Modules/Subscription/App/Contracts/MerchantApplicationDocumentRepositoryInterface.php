<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Contracts;

use DateTimeInterface;
use Modules\Subscription\App\Models\MerchantApplication;
use stdClass;

interface MerchantApplicationDocumentRepositoryInterface
{
    public function lock(int $id): MerchantApplication;

    public function assignedApplication(int $applicationId, int $reviewerId): MerchantApplication;

    public function requestDocument(int $applicationId, string $reference, string $type): void;

    public function documentEntries(int $applicationId): array;

    public function document(int $applicationId, string $reference, bool $lock = false): ?stdClass;

    public function recordUpload(int $applicationId, string $reference, string $key, string $digest): void;

    public function verifyDocument(int $applicationId, string $reference): void;

    public function holdDocument(int $applicationId, string $reference, bool $hold): void;

    public function resetDocument(int $applicationId, string $reference): void;

    public function hasUnverifiedDocuments(int $applicationId): bool;

    public function beginDocumentRetention(int $applicationId, DateTimeInterface $until): void;

    public function expiredDocumentCandidates(): iterable;

    public function clearExpiredFile(int $applicationId, string $reference): void;

    public function logDocumentAccess(int $applicationId, int $reviewerId, string $reference, string $action): void;
}
