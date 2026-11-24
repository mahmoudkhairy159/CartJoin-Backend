<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Modules\SupportTicket\App\Models\SupportTicket;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

interface SupportTicketServiceInterface
{
    public function search(Model $actor, array $filters, int $perPage, ?string $sortBy, string $sortDirection): LengthAwarePaginator;

    public function get(Model $actor, int $id): SupportTicket;

    public function markRead(Model $actor, int $id, int $messageId): void;

    public function submit(Model $actor, array $data, ?string $idempotencyKey): SupportTicket;

    public function followUp(Model $actor, int $id, array $data, ?string $idempotencyKey): SupportTicket;

    public function change(Model $actor, int $id, array $data, string $action): SupportTicket;

    public function download(Model $actor, int $id, ?int $attachmentId): StreamedResponse;

    public function routeLegacy(Model $actor, int $id, int $tenantId, array $data): SupportTicket;

    public function export(array $filters): BinaryFileResponse;
}
