<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Invoice\App\Contracts\InvoiceSequenceAuditRepositoryInterface;
use Modules\Invoice\App\Enums\InvoiceSequenceExceptionKind;
use Modules\Invoice\App\Enums\SequenceDocumentType;
use Modules\Invoice\App\Models\InvoiceSequenceAudit;

final class InvoiceSequenceAuditRepository extends CustomBaseRepository implements InvoiceSequenceAuditRepositoryInterface
{
    private const AUDITS = 'invoice_sequence_audits';

    private const COHORTS = 'invoice_sequence_audit_cohorts';

    private const ORDINALS = 'invoice_sequence_audit_ordinals';

    private const EXCEPTIONS = 'invoice_sequence_audit_exceptions';

    public function model(): string
    {
        return InvoiceSequenceAudit::class;
    }

    public function savedReset(int $tenantId): ?int
    {
        $value = DB::table('invoice_settings')->where('tenant_id', $tenantId)->value('numbering_reset');

        return $value === null ? null : (int) $value;
    }

    public function begin(int $tenantId, CarbonImmutable $asOf, int $reset, int $version): int
    {
        $audit = InvoiceSequenceAudit::query()->updateOrCreate(['tenant_id' => $tenantId], [
            'audited_at' => $asOf,
            'numbering_reset' => $reset,
            'policy_version' => $version,
        ]);
        foreach ([self::ORDINALS, self::EXCEPTIONS, self::COHORTS] as $table) {
            $this->snapshot($table, $tenantId, $audit->id)->delete();
        }

        return $audit->id;
    }

    public function counterBatches(int $tenantId): iterable
    {
        return DB::table('invoice_number_sequences')->where('tenant_id', $tenantId)->select('id', 'series', 'period', 'last_number')
            ->lazyById(self::BATCH)->chunk(self::BATCH);
    }

    public function chunkDocuments(int $tenantId, SequenceDocumentType $type, callable $consume): void
    {
        $query = DB::table($type->sourceTable())->where('tenant_id', $tenantId)
            ->select('id', $type->numberColumn().' as number', 'sequence_series', 'sequence_period', 'sequence_ordinal', 'sequence_policy_version');

        if ($type === SequenceDocumentType::INVOICE) {
            $query->addSelect('series');
        }
        $query->chunkById(self::BATCH, $consume);
    }

    public function stageCohorts(array $cohorts): void
    {
        if ($cohorts !== []) {
            DB::table(self::COHORTS)->insertOrIgnore($cohorts);
        }
    }

    public function stageOrdinals(array $documents): void
    {
        if ($documents !== []) {
            DB::table(self::ORDINALS)->insert($documents);
        }
    }

    public function writeExceptions(array $exceptions): void
    {
        if ($exceptions !== []) {
            DB::table(self::EXCEPTIONS)->insert($exceptions);
        }
    }

    public function cohorts(int $tenantId, int $auditId): iterable
    {
        return $this->snapshot(self::COHORTS, $tenantId, $auditId)->lazyById(self::BATCH);
    }

    public function ordinalPage(object $cohort, int $afterOrdinal, int $afterId): iterable
    {
        return $this->snapshot(self::ORDINALS, $cohort->tenant_id, $cohort->audit_id)
            ->where('series', $cohort->series)->where('period', $cohort->period)
            ->where(fn (Builder $cursor) => $cursor->where('ordinal', '>', $afterOrdinal)
                ->orWhere(fn (Builder $tie) => $tie->where('ordinal', $afterOrdinal)->where('id', '>', $afterId)))
            ->orderBy('ordinal')->orderBy('id')->limit(self::BATCH)->get();
    }

    public function recordCohort(object $cohort, int $issuedCount, int $exceptionCount): void
    {
        $this->snapshot(self::COHORTS, $cohort->tenant_id, $cohort->audit_id)->where('id', $cohort->id)
            ->update(['issued_count' => $issuedCount, 'exception_count' => $exceptionCount]);
    }

    public function clearOrdinals(int $tenantId, int $auditId): void
    {
        $this->snapshot(self::ORDINALS, $tenantId, $auditId)->delete();
    }

    public function integrity(?int $tenantId): array
    {
        return $this->read(self::COHORTS, $tenantId)->orderBy('entry.tenant_id')->orderBy('entry.series')->orderBy('entry.period')->get()->all();
    }

    public function findExceptions(?int $tenantId, array $filters, int $perPage, int $page): LengthAwarePaginator
    {
        return $this->read(self::EXCEPTIONS, $tenantId)
            ->when(isset($filters['series']), fn (Builder $query) => $query->where('entry.series', $filters['series']))
            ->when(isset($filters['period']), fn (Builder $query) => $query->where('entry.period', $filters['period']))
            ->when(isset($filters['kind']), fn (Builder $query) => $query->where('entry.kind', InvoiceSequenceExceptionKind::fromWire($filters['kind'])->value))
            ->orderByDesc('audit.audited_at')->orderBy('entry.id')->paginate($perPage, ['*'], 'page', $page);
    }

    public function documentExceptions(?int $tenantId, SequenceDocumentType $type, int $id): array
    {
        return $this->read(self::EXCEPTIONS, $tenantId)
            ->where('entry.document_type', $type->value)->where('entry.document_id', $id)
            ->orderBy('entry.id')->limit(20)->get()->all();
    }

    public function parentInvoice(int $tenantId, int $creditNoteId): ?int
    {
        $invoiceId = DB::table('credit_notes as note')
            ->join('invoices as invoice', fn (JoinClause $join) => $join->on('invoice.id', '=', 'note.invoice_id')
                ->on('invoice.tenant_id', '=', 'note.tenant_id'))
            ->where('note.tenant_id', $tenantId)->where('note.id', $creditNoteId)->value('invoice.id');

        return $invoiceId === null ? null : (int) $invoiceId;
    }

    public function latestAudit(?int $tenantId): ?string
    {
        return DB::table(self::AUDITS)->when($tenantId !== null, fn (Builder $query) => $query->where('tenant_id', $tenantId))
            ->max('audited_at');
    }

    private function snapshot(string $table, int $tenantId, int $auditId): Builder
    {
        return DB::table($table)->where('tenant_id', $tenantId)->where('audit_id', $auditId);
    }

    private function read(string $table, ?int $tenantId): Builder
    {
        return DB::table($table.' as entry')
            ->join(self::AUDITS.' as audit', fn (JoinClause $join) => $join->on('audit.id', '=', 'entry.audit_id')
                ->on('audit.tenant_id', '=', 'entry.tenant_id'))
            ->when($tenantId !== null, fn (Builder $query) => $query->where('entry.tenant_id', $tenantId))
            ->select('entry.*', 'audit.audited_at', 'audit.numbering_reset', 'audit.policy_version');
    }
}
