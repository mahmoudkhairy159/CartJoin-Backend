<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Contracts;

use Carbon\CarbonImmutable;
use Modules\Invoice\App\Enums\InvoiceNumberingReset;
use Modules\Invoice\App\Models\InvoiceNumberingPolicy;
use Modules\Invoice\App\Models\InvoiceSetting;
use Modules\Tenant\App\Models\Tenant;

interface InvoiceNumberingPolicyRepositoryInterface
{
    public function active(int $tenantId, CarbonImmutable $at, bool $lock = false): ?InvoiceNumberingPolicy;

    public function latest(int $tenantId, bool $lock = false): ?InvoiceNumberingPolicy;

    public function append(array $receipt): void;

    public function nextOrdinal(int $tenantId, string $series, string $period): int;

    public function lockReset(int $tenantId): ?InvoiceNumberingReset;

    public function settings(int $tenantId): ?InvoiceSetting;

    public function ensureSettings(int $tenantId): InvoiceSetting;

    public function updateSettings(InvoiceSetting $settings, array $data): InvoiceSetting;

    public function issuer(int $tenantId): ?Tenant;

    public function timezone(int $tenantId): ?string;
}
