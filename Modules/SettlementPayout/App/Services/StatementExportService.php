<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use App\Exceptions\Tenancy\TenantNotResolvable;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\SettlementPayout\App\Contracts\StatementExportRepositoryInterface;
use Modules\SettlementPayout\App\Contracts\StatementExportServiceInterface;
use Modules\SettlementPayout\App\Contracts\StatementLedgerRepositoryInterface;
use Modules\SettlementPayout\App\Enums\StatementExportStatus;
use Modules\SettlementPayout\App\Enums\StatementExportType;
use Modules\SettlementPayout\App\Exceptions\IncompleteStatementLedger;
use Modules\SettlementPayout\App\Jobs\ExportFinanceStatement;
use Modules\SettlementPayout\App\Models\StatementExport;
use Modules\Vendor\App\Contracts\VendorWorkspaceReadInterface;

final readonly class StatementExportService implements StatementExportServiceInterface
{
    private const DIRECTORY = 'finance-statements';

    public function __construct(private StatementExportRepositoryInterface $exports, private StatementLedgerRepositoryInterface $ledger,
        private StatementCsvWriter $writer, private TenantContextInterface $context, private VendorWorkspaceReadInterface $vendors) {}

    public function request(StatementExportType $type, string $guard, int $actorId, array $filters): StatementExport
    {
        $tenantId = $guard === 'admin-api' ? (int) $filters['tenant_id'] : (int) $this->context->id();
        $vendorId = $guard === 'vendor-api' ? (int) Auth::guard($guard)->user()->vendor_id : (int) $filters['vendor_id'];
        $currencyId = (int) $filters['currency_id'];
        abort_unless($this->accessible($type, $guard, $actorId, $tenantId, $vendorId)
            && $this->ledger->currencyCode($currencyId) !== null, 404);

        $export = $this->exports->createExport([
            'public_id' => (string) Str::uuid(), 'statement_type' => $type,
            'tenant_id' => $tenantId, 'vendor_id' => $vendorId, 'currency_id' => $currencyId,
            'period_start' => CarbonImmutable::parse($filters['from'], 'UTC')->utc()->toDateTimeString(),
            'period_end' => CarbonImmutable::parse($filters['to'], 'UTC')->utc()->toDateTimeString(),
            'actor_surface' => StatementExportType::surface($guard), 'actor_id' => $actorId,
            'status' => StatementExportStatus::QUEUED, 'available_at' => now(), 'expires_at' => now()->addDay(),
        ]);

        DB::afterCommit(fn () => $this->dispatch($export->public_id));

        return $export;
    }

    public function status(StatementExportType $type, string $guard, int $actorId, string $id): StatementExport
    {
        $tenantId = $guard === 'admin-api' ? null : (int) $this->context->id();
        $vendorId = $guard === 'vendor-api' ? (int) Auth::guard($guard)->user()->vendor_id : null;
        $row = $this->exports->forActor($id, $type, $guard, $actorId, $tenantId, $vendorId);
        abort_unless($row !== null && $this->accessible($type, $guard, $actorId, $row->tenant_id, $row->vendor_id), 404);

        return $row;
    }

    public function download(StatementExportType $type, string $guard, int $actorId, string $id): string
    {
        $row = $this->status($type, $guard, $actorId, $id);
        abort_unless($row->status === StatementExportStatus::READY, 404);

        $disk = Storage::disk('local');
        $diskRoot = realpath($disk->path(''));
        $root = realpath($disk->path(self::DIRECTORY));
        $file = realpath($disk->path($this->path($id, $row->attempts)));
        abort_unless($diskRoot !== false && $root === $diskRoot.DIRECTORY_SEPARATOR.self::DIRECTORY
            && $file !== false && is_file($file) && dirname($file) === $root, 404);

        return $file;
    }

    public function process(string $id): void
    {
        $row = $this->exports->claim($id);
        if ($row === null) {
            return;
        }

        $guard = StatementExportType::guard($row->actor_surface);
        $disk = Storage::disk('local');
        $staging = $this->path($id, $row->attempts, staging: true);
        $final = $this->path($id, $row->attempts);
        try {
            if (! $this->accessible($row->statement_type, $guard, $row->actor_id, $row->tenant_id, $row->vendor_id)) {
                $this->exports->finish($row, StatementExportStatus::FAILED, 'access_revoked');

                return;
            }

            $tenant = $this->context->resolve($row->tenant_id, Surface::BACKGROUND_WORK);
            $currencyCode = $this->ledger->currencyCode($row->currency_id);
            if ($currencyCode === null) {
                $this->exports->finish($row, StatementExportStatus::FAILED, 'currency_unavailable');

                return;
            }

            $stream = tmpfile();
            if ($stream === false) {
                throw new \RuntimeException('Could not open a temporary statement export.');
            }
            try {
                // The balance and detail reads share one database snapshot.
                $this->context->run($tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK,
                    fn () => DB::transaction(fn () => $this->writer->write($row, $currencyCode, $stream)));
                if (! rewind($stream) || ! $disk->put($staging, $stream, 'private')) {
                    throw new \RuntimeException('Could not stage the private statement file.');
                }
            } finally {
                fclose($stream);
            }

            DB::transaction(function () use ($row, $guard, $disk, $staging, $final): void {
                if ($this->exports->lock($row) === null) {
                    return;
                }
                if (! $this->accessible($row->statement_type, $guard, $row->actor_id, $row->tenant_id, $row->vendor_id)) {
                    $this->exports->finish($row, StatementExportStatus::FAILED, 'access_revoked');

                    return;
                }
                if (! $disk->move($staging, $final)) {
                    throw new \RuntimeException('Could not publish the private statement file.');
                }
                if (! $this->exports->finish($row, StatementExportStatus::READY)) {
                    $disk->delete($final);
                }
            });
        } catch (IncompleteStatementLedger) {
            $this->exports->finish($row, StatementExportStatus::FAILED, 'ledger_incomplete');
        } catch (\Throwable $exception) {
            report($exception);
            $this->exports->finish($row, StatementExportStatus::QUEUED, 'generation_failed');
        } finally {
            if ($disk->exists($staging)) {
                $disk->delete($staging);
            }
        }
    }

    public function repair(): void
    {
        $disk = Storage::disk('local');
        foreach ($this->exports->expired() as $row) {
            try {
                $paths = [];
                for ($attempt = 1; $attempt <= $row->attempts; $attempt++) {
                    $paths[] = $this->path($row->public_id, $attempt);
                    $paths[] = $this->path($row->public_id, $attempt, staging: true);
                }
                if ($disk->delete($paths)) {
                    $this->exports->forget($row);
                }
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        foreach ($this->exports->redispatchable() as $row) {
            $this->dispatch($row->public_id);
        }
    }

    private function accessible(StatementExportType $type, string $guard, int $id, int $tenantId, int $vendorId): bool
    {
        $actor = Auth::guard($guard)->getProvider()->retrieveById($id);
        if ($actor === null || ! (bool) $actor->is_active || (bool) $actor->blocked
            || $actor->deleted_by_user_at !== null || ! $actor->hasPermission($type->permission($guard))) {
            return false;
        }
        if (($guard === 'tenant-api' && (int) $actor->tenant_id !== $tenantId)
            || ($guard === 'vendor-api' && ((int) $actor->vendor_id !== $vendorId || ! $this->vendors->vendorActive($vendorId)))) {
            return false;
        }
        try {
            $this->context->resolve($tenantId, Surface::BACKGROUND_WORK);
        } catch (TenantNotResolvable) {
            return false;
        }

        return $this->vendors->isApproved($tenantId, $vendorId);
    }

    private function dispatch(string $id): void
    {
        try {
            ExportFinanceStatement::dispatch($id);
        } catch (\Throwable $exception) {
            // The stored queued request will be recovered if broker dispatch fails.
            report($exception);
        }
    }

    private function path(string $id, int $attempt, bool $staging = false): string
    {
        if (! Str::isUuid($id)) {
            throw new \LogicException('Invalid statement export identifier.');
        }

        return self::DIRECTORY.'/'.$id.'-'.$attempt.'.csv'.($staging ? '.part' : '');
    }
}
