<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Contracts;

use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

interface MerchantApplicationDocumentsInterface
{
    public function listForReviewer(int $applicationId, int $reviewerId): array;

    public function request(int $applicationId, int $reviewerId, string $type): array;

    public function listForApplicant(array $identity): array;

    public function upload(array $identity, string $reference, UploadedFile $file): array;

    public function review(int $applicationId, int $reviewerId, string $reference): array;

    public function updateHold(int $applicationId, int $reviewerId, string $reference, bool $hold): array;

    public function returnForReplacement(int $applicationId, int $reviewerId, string $reference): array;

    public function download(int $applicationId, int $reviewerId, string $reference): StreamedResponse;
}
