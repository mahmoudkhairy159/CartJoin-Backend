<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Invoice\App\Contracts\InvoiceNumberingPolicyRepositoryInterface;
use Modules\Invoice\App\Enums\InvoiceNumberingReset;
use Modules\Invoice\App\Models\InvoiceNumberingPolicy;
use Modules\Invoice\App\Models\InvoiceNumberSequence;
use Modules\Invoice\App\Models\InvoiceSetting;
use Modules\Invoice\App\Repositories\Concerns\ChecksDocumentWrites;
use Modules\Tenant\App\Models\Tenant;

class InvoiceNumberingPolicyRepository extends CustomBaseRepository implements InvoiceNumberingPolicyRepositoryInterface
{
    use ChecksDocumentWrites;

    public function model(): string
    {
        return InvoiceNumberingPolicy::class;
    }

    public function active(int $tenantId, CarbonImmutable $at, bool $lock = false): ?InvoiceNumberingPolicy
    {
        return $this->forTenant($tenantId)->where('effective_on', '<=', $at->toDateString())
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())->first();
    }

    public function latest(int $tenantId, bool $lock = false): ?InvoiceNumberingPolicy
    {
        return $this->forTenant($tenantId)->when($lock, fn (Builder $query) => $query->lockForUpdate())->first();
    }

    public function append(array $receipt): void
    {
        $this->persistDocument(new InvoiceNumberingPolicy($receipt));
    }

    public function nextOrdinal(int $tenantId, string $series, string $period): int
    {
        $key = ['tenant_id' => $tenantId, 'series' => $series, 'period' => $period];
        $sequence = InvoiceNumberSequence::query()->where($key)->lockForUpdate()->first()
            ?? $this->persistDocument(new InvoiceNumberSequence($key + ['last_number' => 0]));
        if ($sequence->increment('last_number') !== 1) {
            throw new \RuntimeException('Could not advance InvoiceNumberSequence.');
        }

        return (int) $sequence->last_number;
    }

    public function lockReset(int $tenantId): ?InvoiceNumberingReset
    {
        return InvoiceSetting::query()->where('tenant_id', $tenantId)->lockForUpdate()->first()?->numbering_reset;
    }

    public function settings(int $tenantId): ?InvoiceSetting
    {
        return InvoiceSetting::query()->where('tenant_id', $tenantId)->first();
    }

    public function ensureSettings(int $tenantId): InvoiceSetting
    {
        $settings = InvoiceSetting::firstOrCreate(
            ['tenant_id' => $tenantId],
            ['is_enabled' => 1, 'numbering_reset' => InvoiceNumberingReset::MONTHLY->value],
        );
        if (! $settings->exists) {
            throw new \RuntimeException('Could not persist InvoiceSetting.');
        }

        return $settings;
    }

    public function updateSettings(InvoiceSetting $settings, array $data): InvoiceSetting
    {
        $this->persistDocument($settings->fill($data));

        return InvoiceSetting::query()->where('tenant_id', $settings->tenant_id)->findOrFail($settings->id);
    }

    public function issuer(int $tenantId): ?Tenant
    {
        return Tenant::find($tenantId);
    }

    public function timezone(int $tenantId): ?string
    {
        $timezone = DB::table('tenant_settings')->where('tenant_id', $tenantId)->value('timezone');

        return is_string($timezone) && $timezone !== '' ? $timezone : null;
    }

    private function forTenant(int $tenantId): Builder
    {
        return InvoiceNumberingPolicy::where('tenant_id', $tenantId)->orderByDesc('version');
    }
}
