<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Modules\Admin\App\Models\Admin;
use Modules\GiftCard\App\Models\GiftCardCase;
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
}
