<?php

declare(strict_types=1);

namespace Modules\Auth\App\Contracts;

use Modules\Auth\App\Models\VerifiedCustomerSocialLink;

interface VerifiedCustomerSocialLinkRepositoryInterface
{
    public function forUser(int $userId): ?VerifiedCustomerSocialLink;

    public function link(int $userId, string $subjectHash): VerifiedCustomerSocialLink;

    public function removeOwned(int $userId, VerifiedCustomerSocialLink $link): void;
}
