<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Contracts;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\Faqs\App\Models\Faq;

interface FaqServiceInterface extends BaseServiceInterface
{
    /**
     * Find a single FAQ scoped to a specific tenant.
     * Throws ModelNotFoundException if not found or wrong tenant (→ 404).
     */
    public function findOneByIdForTenant(int $id, int $tenantId, array $with = []): Model;

    /**
     * Toggle the is_active status of a FAQ.
     * When $tenantId is provided, the lookup is tenant-scoped.
     */
    public function toggleIsActive(int $id, int $tenantId): bool;

    public function setPublication(int $id, int $tenantId, bool $active): Faq;

    public function publicList(int $tenantId, array $filters, int $perPage): LengthAwarePaginator;

    public function publicDetail(int $id, int $tenantId): Faq;

    /** @return array{helpful_count:int,not_helpful_count:int,viewer_vote:?int} */
    public function helpfulness(Faq $faq, ?string $viewer): array;

    /** @return array{helpful_count:int,not_helpful_count:int,viewer_vote:?int} */
    public function saveHelpfulness(int $id, int $tenantId, string $viewer, bool $helpful): array;

    /**
     * Reorder FAQs by updating sort_order according to the given ordered IDs.
     *
     * @param  array<int, int>  $orderedIds
     */
    public function reorder(array $orderedIds, int $tenantId): void;
}
