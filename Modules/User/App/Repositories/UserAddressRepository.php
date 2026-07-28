<?php

declare(strict_types=1);

namespace Modules\User\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\User\App\Models\UserAddress;

class UserAddressRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return UserAddress::class;
    }

    /**
     * Addresses carry no file uploads — override the default image mapping so
     * the base repository never invokes the model's file directory (which
     * UserAddress, a non-upload model, does not define).
     */
    protected function fileFields(): array
    {
        return [];
    }

    /**
     * Addresses are a pure sub-resource of the authenticated customer — every
     * read/write below is scoped to the owner's user_id, which the controller
     * derives from guard context (never the request body). A foreign address
     * therefore resolves to null/404, not 403 (Constitution Principle I).
     */
}
