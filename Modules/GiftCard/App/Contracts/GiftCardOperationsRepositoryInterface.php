<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Modules\Admin\App\Models\Admin;
use Modules\GiftCard\App\Enums\GiftCardCaseKind;
use Modules\GiftCard\App\Models\GiftCardCase;
use Modules\GiftCard\App\Models\GiftCardExport;
use Modules\GiftCard\App\Models\GiftCardReconciliationRun;

interface GiftCardOperationsRepositoryInterface
{
    public function cases(?int $tenantId): Builder;

    public function runs(?int $tenantId): Builder;

    public function exports(int $tenantId): Builder;

    public function latestFindings(?int $tenantId): iterable;

    public function source(string $table, int $tenantId): QueryBuilder;

    public function activeAdmins(): iterable;

    public function admin(int $id): Admin;

    public function reserveNotification(GiftCardCase $case, int $sequence, string $surface, int $recipientId): bool;

    public function appendCaseEvent(GiftCardCase $case, string $action, ?int $actorId, ?string $actorType, ?string $reason, array $details): void;

    public function storeFinding(GiftCardReconciliationRun $run, GiftCardCase $case, array $snapshot): void;

    public function caseForFinding(int $tenantId, GiftCardCaseKind $kind, string $fingerprint, array $defaults): GiftCardCase;

    public function saveCase(GiftCardCase $case, array $changes = []): void;

    public function runForOperation(int $tenantId, string $key, array $defaults): GiftCardReconciliationRun;

    public function updateRun(GiftCardReconciliationRun $run, array $changes): void;

    public function failRun(int $tenantId, string $publicId): void;

    public function createExport(int $tenantId, int $actorId, string $publicId): GiftCardExport;

    public function pendingExport(int $tenantId, int $actorId, string $publicId): ?GiftCardExport;

    public function updateExport(GiftCardExport $export, array $changes): void;

    public function failExport(int $tenantId, int $actorId, string $publicId): void;

    public function deleteExpiredExport(int $tenantId, int $id): void;
}
