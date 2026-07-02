<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;

interface SupportTicketServiceInterface extends BaseServiceInterface
{
    /**
     * Get paginated support tickets created by the given polymorphic creator.
     */
    public function getByCreator(
        string $creatorType,
        int $creatorId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        $perPage = 15,
        array $withCount = []
    ): LengthAwarePaginator;
}
