<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Contracts;

use Modules\Invoice\App\Enums\SequenceDocumentType;

interface InvoiceSequenceAuditInterface
{
    public function refresh(int $tenantId): void;

    public function integrity(?int $tenantId): array;

    public function exceptions(?int $tenantId, array $filters): array;

    public function document(?int $tenantId, SequenceDocumentType $type, int $id): array;
}
