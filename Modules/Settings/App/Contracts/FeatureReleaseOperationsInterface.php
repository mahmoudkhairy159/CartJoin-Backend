<?php

declare(strict_types=1);

namespace Modules\Settings\App\Contracts;

interface FeatureReleaseOperationsInterface
{
    public function health(string $key): array;

    public function queueNotice(string $key, int $revision, int $actorId, array $copy): array;

    public function deliverNotice(int $noticeId): void;

    public function recoverPendingNotices(): void;

    public function recordFlashCheckoutConflict(bool $reservationRejected): void;
}
