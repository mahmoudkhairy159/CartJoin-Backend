<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Contracts;

use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Vendor\App\Enums\SellerApplicationStatus;
use Modules\Vendor\App\Models\SellerApplication;

interface SellerApplicationRepositoryInterface
{
    public function lockSubmission(array $data, string $email, string $reference): SellerApplication;

    public function issueChallenge(array $data, string $email, string $challengeHash, DateTimeInterface $expiresAt): void;

    public function consumeChallenge(string $email, string $challengeHash, string $passwordHash): bool;

    public function pendingPage(): LengthAwarePaginator;

    public function lockPending(string $reference): SellerApplication;

    public function identityExists(string $email, string $phone): bool;

    public function createOwner(int $vendorId, SellerApplication $application): void;

    public function recordDecision(string $reference, SellerApplicationStatus $status, ?int $vendorId, ?int $reviewerId): void;
}
