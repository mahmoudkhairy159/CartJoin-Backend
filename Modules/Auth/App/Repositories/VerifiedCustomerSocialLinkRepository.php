<?php

declare(strict_types=1);

namespace Modules\Auth\App\Repositories;

use Modules\Auth\App\Contracts\VerifiedCustomerSocialLinkRepositoryInterface;
use Modules\Auth\App\Models\VerifiedCustomerSocialLink;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;

final class VerifiedCustomerSocialLinkRepository extends CustomBaseRepository implements VerifiedCustomerSocialLinkRepositoryInterface
{
    public function model(): string
    {
        return VerifiedCustomerSocialLink::class;
    }

    public function forUser(int $userId): ?VerifiedCustomerSocialLink
    {
        return VerifiedCustomerSocialLink::query()->where('user_id', $userId)->first();
    }

    public function link(int $userId, string $subjectHash): VerifiedCustomerSocialLink
    {
        $link = new VerifiedCustomerSocialLink([
            'user_id' => $userId,
            'google_subject_hash' => $subjectHash,
        ]);
        if (! $link->save()) {
            throw new \RuntimeException('Customer identity link was not saved.');
        }

        return $link;
    }

    public function removeOwned(int $userId, VerifiedCustomerSocialLink $link): void
    {
        if ((int) $link->user_id !== $userId || ! $link->delete()) {
            throw new \RuntimeException('Customer identity link was not removed.');
        }
    }
}
