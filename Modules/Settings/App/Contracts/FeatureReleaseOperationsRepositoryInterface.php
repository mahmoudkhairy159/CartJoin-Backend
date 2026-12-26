<?php

declare(strict_types=1);

namespace Modules\Settings\App\Contracts;

use Illuminate\Support\LazyCollection;
use Modules\Settings\App\Models\FeatureReleaseNotice;

interface FeatureReleaseOperationsRepositoryInterface
{
    public function noticeForRevision(string $key, int $revision): ?FeatureReleaseNotice;

    public function notice(int $id, bool $lock = false): ?FeatureReleaseNotice;

    public function createNotice(array $data): FeatureReleaseNotice;

    public function finishNotice(FeatureReleaseNotice $notice, int $recipientCount): void;

    public function pendingNoticeIds(): array;

    public function owners(int $tenantId): LazyCollection;

    public function checkoutCounts(): array;

    public function recordConflict(bool $reservationRejected): void;

    public function pruneCounts(): void;
}
