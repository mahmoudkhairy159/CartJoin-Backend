<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\SettlementPayout\App\Models\SettlementPaymentEvidence;

interface SettlementPaymentEvidenceServiceInterface
{
    public function list(int $tenantId, array $filters): LengthAwarePaginator;

    public function submit(int $tenantId, int $actorId, array $input): SettlementPaymentEvidence;

    public function review(int $tenantId, int $actorId, int $id, bool $approved, string $note): SettlementPaymentEvidence;
}
