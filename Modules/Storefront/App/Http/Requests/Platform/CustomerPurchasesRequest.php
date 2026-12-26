<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Requests\Platform;

use Modules\Storefront\App\Http\Requests\Discovery\DiscoveryPageRequest;

final class CustomerPurchasesRequest extends DiscoveryPageRequest
{
    public function authorize(): bool
    {
        $user = $this->user('user-api');

        return $user && $user->is_active && ! $user->is_guest && ! $user->blocked && ! $user->deleted_by_user_at;
    }
}
