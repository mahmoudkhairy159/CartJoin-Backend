<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Faqs\App\Models\Faq;

interface FaqRepositoryInterface extends CrudRepositoryInterface
{
    public function findOneByIdForTenant(int $id, int $tenantId, array $with = [], array $selected = [], array $withCount = []): Model;

    public function lockForWrite(int $id, ?int $tenantId): Faq;

    public function publicQuery(int $tenantId, array $filters = []): Builder;

    public function recordHelpfulness(Faq $faq, string $viewer, bool $helpful): void;

    public function helpfulness(Faq $faq, ?string $viewer): array;

    public function reorder(array $orderedIds, int $tenantId): void;

    public function setPublication(Faq $record, array $changes): void;
}
