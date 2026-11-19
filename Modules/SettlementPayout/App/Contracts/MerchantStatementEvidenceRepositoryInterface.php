<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Contracts;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Modules\SettlementPayout\App\Models\Settlement;

interface MerchantStatementEvidenceRepositoryInterface
{
    public function available(): bool;

    public function rolloutAt(): ?string;

    public function retainOrigin(array $row): void;

    public function origin(int $tenantId, int $statementId): ?object;

    public function statement(int $tenantId, int $statementId): ?Settlement;

    public function lines(int $tenantId, int $statementId): Collection;

    public function receipt(int $tenantId, int $statementId): ?object;

    public function retainReceipt(array $row): void;

    public function firstReceipt(int $tenantId, int $vendorId, CarbonImmutable $from, CarbonImmutable $asOf): ?object;

    public function diagnostics(int $tenantId, int $vendorId, CarbonImmutable $from, CarbonImmutable $asOf): array;

    public function pending(int $afterId): array;
}
