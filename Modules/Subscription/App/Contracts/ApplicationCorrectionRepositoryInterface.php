<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Contracts;

use Modules\Subscription\App\Models\MerchantApplication;

interface ApplicationCorrectionRepositoryInterface
{
    public function byReferenceAndPhone(string $reference, string $phone, bool $lock = false): ?MerchantApplication;

    public function hasOutstandingUploads(int $applicationId): bool;

    public function review(MerchantApplication $application, ?int $reviewerId, string $notes): void;

    public function saveCorrection(MerchantApplication $application, array $changes): void;

    public function recordCorrectionFailure(MerchantApplication $application): void;
}
