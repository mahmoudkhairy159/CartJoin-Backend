<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Contracts;

use Illuminate\Database\Eloquent\Model;
use Modules\GiftCard\App\Enums\GiftCardCaseKind;
use Symfony\Component\HttpFoundation\StreamedResponse;

interface GiftCardOperationsInterface
{
    public function cases(?int $tenantId, GiftCardCaseKind $kind, array $filters): array;

    public function case(?int $tenantId, GiftCardCaseKind $kind, string $publicId, Model $actor): array;

    public function command(?int $tenantId, GiftCardCaseKind $kind, string $publicId, string $action, Model $actor, array $input): array;

    public function runs(?int $tenantId, array $filters, Model $actor): array;

    public function run(?int $tenantId, string $publicId, array $filters): array;

    public function startRun(int $tenantId, Model $actor, string $key): array;

    public function legacyReconciliation(?int $tenantId): array;

    public function securityStatus(?int $tenantId): array;

    public function exports(int $tenantId, int $actorId, array $filters): array;

    public function exportStatus(int $tenantId, int $actorId, string $publicId): array;

    public function download(int $tenantId, int $actorId, string $publicId): StreamedResponse;
}
