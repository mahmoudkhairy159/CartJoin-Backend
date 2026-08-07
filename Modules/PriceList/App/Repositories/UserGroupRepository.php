<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\PriceList\App\Models\UserGroup;

class UserGroupRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return UserGroup::class;
    }

    protected function fileFields(): array
    {
        return [];
    }
}
