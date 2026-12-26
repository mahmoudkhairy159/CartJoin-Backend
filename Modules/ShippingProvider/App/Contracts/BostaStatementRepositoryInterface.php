<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\ShippingProvider\App\Models\BostaStatementBatch;
use Modules\ShippingProvider\App\Models\BostaStatementEntry;
use Modules\ShippingProvider\App\Models\BostaStatementReview;

interface BostaStatementRepositoryInterface
{
    public function batch(int $tenantId, int $bindingId, string $statementKey): ?BostaStatementBatch;

    public function findBatch(int $tenantId, int $batchId): BostaStatementBatch;

    public function batchEntries(int $tenantId, int $bindingId, int $batchId): iterable;

    public function entries(int $tenantId, int $bindingId, array $sourceKeys): array;

    public function entryEvidence(int $tenantId, int $entryId, bool $original = false): array;

    public function bookingEntries(int $tenantId, int $bindingId, int $bookingId): iterable;

    public function batchReviews(int $tenantId, int $batchId): iterable;

    public function latestBookingReview(int $tenantId, int $bindingId, int $bookingId): ?BostaStatementReview;

    public function createBatch(array $attributes): BostaStatementBatch;

    public function createEntry(array $attributes): BostaStatementEntry;

    public function attach(int $tenantId, int $batchId, int $entryId, int $position): void;

    public function allocate(array $attributes): void;

    public function review(array $attributes): void;

    public function paginateAttention(int $tenantId, int $perPage, int $page): LengthAwarePaginator;
}
