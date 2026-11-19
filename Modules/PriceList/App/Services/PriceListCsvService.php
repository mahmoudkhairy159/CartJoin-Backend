<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\PriceList\App\Contracts\PriceListCsvServiceInterface;
use Modules\PriceList\App\Contracts\PriceListVersionServiceInterface;
use Modules\PriceList\App\Enums\PriceListCsvKind;
use Modules\PriceList\App\Enums\PriceListCsvStatus;
use Modules\PriceList\App\Exceptions\PriceListRevisionConflict;
use Modules\PriceList\App\Jobs\RunPriceListCsv;
use Modules\PriceList\App\Models\PriceListCsvRun;
use Modules\PriceList\App\Models\PriceListVersion;
use Modules\PriceList\App\Repositories\PriceListCsvRepository;
use Modules\PriceList\App\Support\PriceListCsvFormat;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final readonly class PriceListCsvService implements PriceListCsvServiceInterface
{
    public function __construct(
        private TenantContextInterface $tenant,
        private PriceListVersionServiceInterface $versions,
        private PriceListCsvRepository $runs,
        private PriceListCsvFormat $format,
    ) {}

    public function startImport(int $listId, int $expectedRevision, UploadedFile $file): PriceListCsvRun
    {
        $maximumBytes = PriceListCsvFormat::MAX_FILE_KIB * 1024;
        $csv = file_get_contents($file->getPathname(), false, null, 0, $maximumBytes + 1);
        if ($csv === false || strlen($csv) > $maximumBytes || ! mb_check_encoding($csv, 'UTF-8')) {
            throw ValidationException::withMessages(['file' => __('pricelist::csv.errors.invalid-file')]);
        }

        return $this->enqueue($listId, $expectedRevision, PriceListCsvKind::IMPORT, $csv);
    }

    public function showImport(int $listId, string $runId): PriceListCsvRun
    {
        return $this->lookup($listId, $runId, PriceListCsvKind::IMPORT);
    }

    public function applyImport(int $listId, string $runId, int $expectedRevision): PriceListCsvRun
    {
        return DB::transaction(function () use ($listId, $runId, $expectedRevision): PriceListCsvRun {
            $run = $this->lookup($listId, $runId, PriceListCsvKind::IMPORT, true);
            if ($run->draft_revision !== $expectedRevision) {
                throw new PriceListRevisionConflict($run->applied_revision ?? $run->draft_revision);
            }
            if ($run->status === PriceListCsvStatus::APPLIED) {
                return $run;
            }
            abort_unless($run->status === PriceListCsvStatus::READY, 409, __('pricelist::csv.errors.not-ready'));

            $revision = $this->versions->upsertImportedItems($listId, (int) $run->price_list_version_id, $expectedRevision, $run->validated_rows);
            $run->forceFill([
                'status' => PriceListCsvStatus::APPLIED,
                'applied_revision' => $revision,
                'validated_rows' => null,
            ])->save();

            return $run;
        }, 3);
    }

    public function startExport(int $listId, int $expectedRevision): PriceListCsvRun
    {
        return $this->enqueue($listId, $expectedRevision, PriceListCsvKind::EXPORT);
    }

    public function showExport(int $listId, string $runId): PriceListCsvRun
    {
        return $this->lookup($listId, $runId, PriceListCsvKind::EXPORT);
    }

    public function download(int $listId, string $runId): array
    {
        $run = $this->showExport($listId, $runId);
        abort_unless($run->status === PriceListCsvStatus::READY && is_string($run->csv), 404);

        return [
            'filename' => "price-list-{$listId}-draft-{$run->price_list_version_id}-revision-{$run->draft_revision}.csv",
            'contents' => $run->csv,
        ];
    }

    public function run(string $runId, int $tenantId): void
    {
        abort_unless($this->tenant->id() === $tenantId, 404);
        $run = $this->claim($runId, $tenantId);
        if ($run === null) {
            return;
        }
        try {
            if (! $this->actorCanStillRun($run)) {
                $this->failWith($runId, $tenantId, 'access-revoked');

                return;
            }

            $result = $run->kind === PriceListCsvKind::IMPORT ? $this->dryRun($run) : $this->export($run);
            $this->finish($runId, $tenantId, $result);
        } catch (PriceListRevisionConflict|ModelNotFoundException $exception) {
            $this->failWith($runId, $tenantId, 'stale-draft');
        } catch (HttpExceptionInterface $exception) {
            if (in_array($exception->getStatusCode(), [404, 409], true)) {
                $this->failWith($runId, $tenantId, 'stale-draft');

                return;
            }
            throw $exception;
        } catch (Throwable $exception) {
            $this->fail($runId, $tenantId);
            throw $exception;
        }
    }

    public function fail(string $runId, int $tenantId): void
    {
        $this->failWith($runId, $tenantId, 'failed');
    }

    private function enqueue(int $listId, int $expectedRevision, PriceListCsvKind $kind, ?string $csv = null): PriceListCsvRun
    {
        [$tenantId, $actorId] = $this->actingStaff();

        return DB::transaction(function () use ($tenantId, $actorId, $listId, $expectedRevision, $kind, $csv): PriceListCsvRun {
            $draft = $this->versions->lockDraft($listId, $expectedRevision);
            $run = $this->runs->createRun([
                'tenant_id' => $tenantId,
                'tenant_admin_id' => $actorId,
                'price_list_id' => $listId,
                'price_list_version_id' => $draft->id,
                'draft_revision' => $expectedRevision,
                'kind' => $kind,
                'status' => PriceListCsvStatus::QUEUED,
                'csv' => $csv,
                'expires_at' => now()->addDay(),
            ]);
            RunPriceListCsv::dispatch($run->id, $tenantId, $kind)->afterCommit();

            return $run;
        }, 3);
    }

    private function lookup(int $listId, string $runId, PriceListCsvKind $kind, bool $lock = false): PriceListCsvRun
    {
        [$tenantId, $actorId] = $this->actingStaff();
        $query = $this->runs->forActor($tenantId, $actorId, $listId, $runId, $kind);

        return ($lock ? $query->lockForUpdate() : $query)->firstOrFail();
    }

    /** @return array{int, int} */
    private function actingStaff(): array
    {
        $tenantId = $this->tenant->id();
        $actor = Auth::guard('tenant-api')->user();
        abort_unless($actor !== null, 401);
        abort_unless($tenantId !== null && (int) $actor->tenant_id === $tenantId, 404);

        return [$tenantId, (int) $actor->getAuthIdentifier()];
    }

    private function actorCanStillRun(PriceListCsvRun $run): bool
    {
        $actor = Auth::guard('tenant-api')->getProvider()->retrieveById($run->tenant_admin_id);

        return $actor !== null && (int) $actor->tenant_id === (int) $run->tenant_id
            && (bool) $actor->is_active && ! $actor->blocked && $actor->deleted_by_user_at === null
            && $actor->hasPermission($run->kind->permission());
    }

    private function claim(string $runId, int $tenantId): ?PriceListCsvRun
    {
        return DB::transaction(function () use ($runId, $tenantId): ?PriceListCsvRun {
            $run = $this->runs->forWorker($tenantId, $runId)->where('expires_at', '>', now())->lockForUpdate()->first();
            if ($run?->status !== PriceListCsvStatus::QUEUED) {
                return null;
            }
            $run->forceFill(['status' => PriceListCsvStatus::PROCESSING])->save();

            return $run;
        }, 3);
    }

    private function dryRun(PriceListCsvRun $run): array
    {
        $percentage = DB::transaction(fn (): bool => $this->matchDraft($run)->percentage_adjustment !== null, 3);
        $validated = $this->format->validate($run->csv, (int) $run->tenant_id, $percentage);

        return $validated + [
            'status' => $validated['error_count'] === 0 ? PriceListCsvStatus::READY : PriceListCsvStatus::INVALID,
            'csv' => null,
        ];
    }

    private function export(PriceListCsvRun $run): array
    {
        $rows = DB::transaction(function () use ($run) {
            $draft = $this->matchDraft($run);

            return $this->runs->exportRows((int) $run->tenant_id, (int) $run->price_list_id, $draft->id, PriceListCsvFormat::MAX_ROWS + 1);
        }, 3);

        if ($rows->count() > PriceListCsvFormat::MAX_ROWS) {
            return $this->failure('row-limit');
        }
        if ($rows->contains(static fn (object $row): bool => $row->sku === null || $row->sku === '')) {
            return $this->failure('export-sku');
        }

        return ['status' => PriceListCsvStatus::READY, 'row_count' => $rows->count(), 'csv' => $this->format->write($rows)];
    }

    private function matchDraft(PriceListCsvRun $run): PriceListVersion
    {
        $draft = $this->versions->lockDraft((int) $run->price_list_id, $run->draft_revision);
        if ((int) $draft->id !== (int) $run->price_list_version_id) {
            throw new PriceListRevisionConflict($draft->revision);
        }

        return $draft;
    }

    private function finish(string $runId, int $tenantId, array $result): void
    {
        DB::transaction(function () use ($runId, $tenantId, $result): void {
            $run = $this->runs->forWorker($tenantId, $runId)->lockForUpdate()->first();
            if ($run?->status === PriceListCsvStatus::PROCESSING) {
                $run->forceFill($result)->save();
            }
        }, 3);
    }

    private function failWith(string $runId, int $tenantId, string $code): void
    {
        DB::transaction(function () use ($runId, $tenantId, $code): void {
            $run = $this->runs->forWorker($tenantId, $runId)->lockForUpdate()->first();
            if ($run && in_array($run->status, [PriceListCsvStatus::QUEUED, PriceListCsvStatus::PROCESSING], true)) {
                $run->forceFill($this->failure($code))->save();
            }
        }, 3);
    }

    private function failure(string $code): array
    {
        return [
            'status' => PriceListCsvStatus::FAILED,
            'error_count' => 1,
            'errors' => [['row' => 0, 'code' => $code]],
            'validated_rows' => null,
            'csv' => null,
        ];
    }
}
