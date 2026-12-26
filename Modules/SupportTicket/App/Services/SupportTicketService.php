<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Surface;
use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Admin\App\Models\Admin;
use Modules\Order\App\Models\Order;
use Modules\SupportTicket\App\Contracts\SupportTicketRepositoryInterface;
use Modules\SupportTicket\App\Contracts\SupportTicketServiceInterface;
use Modules\SupportTicket\App\Enums\SupportTicketActivityType as Activity;
use Modules\SupportTicket\App\Enums\SupportTicketPriority as Priority;
use Modules\SupportTicket\App\Enums\SupportTicketStatus as Status;
use Modules\SupportTicket\App\Enums\SupportTicketTopic as Topic;
use Modules\SupportTicket\App\Enums\SupportTicketVisibility as Visibility;
use Modules\SupportTicket\App\Exports\SupportTicketReportExport;
use Modules\SupportTicket\App\Models\SupportTicket;
use Modules\SupportTicket\App\Models\SupportTicketActivity;
use Modules\SupportTicket\App\Models\SupportTicketAttachment;
use Modules\SupportTicket\App\Support\SupportTicketActors;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\TenantCustomer;
use Modules\User\App\Models\User;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class SupportTicketService implements SupportTicketServiceInterface
{
    public function __construct(
        private readonly SupportTicketRepositoryInterface $tickets,
        private readonly TenantContextInterface $context,
        private readonly SupportTicketAttachments $attachments,
        private readonly SupportTicketNotifications $notifications,
        private readonly SupportTicketRouting $routing,
    ) {}

    public function search(Model $actor, array $filters, int $perPage, ?string $sortBy, string $sortDirection): LengthAwarePaginator
    {
        $filters = $this->normalizeFilters($filters);
        $column = in_array($sortBy, SupportTicket::SORTABLE_COLUMNS, true)
            ? $sortBy : 'created_at';
        $direction = strtolower($sortDirection) === 'asc' ? 'asc' : 'desc';

        return $this->tickets->withUnread($this->scope($actor)->filter($filters), $actor)
            ->when(! $actor instanceof User, fn (Builder $query) => $query->with('creator'))
            ->orderBy($column, $direction)
            ->when($column !== 'id', fn (Builder $query) => $query->orderBy('id', $direction))
            ->paginate(ApiPagination::limit($perPage));
    }

    public function get(Model $actor, int $id): SupportTicket
    {
        $ticket = $this->tickets->withUnread($this->scope($actor), $actor)->findOrFail($id);

        if (! $actor instanceof User) {
            $ticket->load('creator');
        }

        return $this->tickets->detail($ticket, $actor instanceof User);
    }

    public function markRead(Model $actor, int $id, int $messageId): void
    {
        DB::transaction(function () use ($actor, $id, $messageId): void {
            $ticket = $this->scope($actor)->lockForUpdate()->findOrFail($id);
            $this->tickets->markRead($ticket, $actor, $messageId);
        });
    }

    public function submit(Model $actor, array $data, ?string $idempotencyKey): SupportTicket
    {
        abort_unless($actor instanceof User, 403);

        return $this->open($actor, $data, $idempotencyKey);
    }

    public function followUp(Model $actor, int $id, array $data, ?string $idempotencyKey): SupportTicket
    {
        abort_unless($actor instanceof User, 403);
        $parent = $this->scope($actor)->findOrFail($id);
        abort_unless($parent->status === Status::CLOSED, 409, __('supportticket::app.errors.closed-follow-up'));

        return $this->open($actor, [
            'subject' => $parent->subject,
            'description' => $data['body'],
            'order_id' => $parent->order_id,
            'topic' => $parent->topic->value,
            'attachments' => $data['attachments'] ?? [],
        ], $idempotencyKey, $parent);
    }

    private function open(User $customer, array $data, ?string $idempotencyKey, ?SupportTicket $parent = null): SupportTicket
    {
        $tenantId = $this->tenantId();
        $files = $data['attachments'] ?? [];
        if (isset($data['image'])) {
            $files[] = $data['image'];
        }
        if (count($files) > SupportTicketAttachments::MAX_FILES) {
            throw ValidationException::withMessages(['attachments' => __('supportticket::app.errors.attachment-count')]);
        }

        $priority = Priority::from((int) ($data['priority'] ?? Priority::NORMAL->value));
        $topic = Topic::from((int) ($data['topic'] ?? (isset($data['order_id']) ? Topic::ORDER->value : Topic::GENERAL->value)));
        $scope = $this->scope($customer);
        $key = $this->normalizeKey($idempotencyKey);
        $fingerprint = $key === null ? null : hash('sha256', serialize([
            $data['subject'], $data['description'], $priority->value, $topic->value, (int) ($data['order_id'] ?? 0), $parent?->id,
            array_map(fn (UploadedFile $file) => [$file->getClientOriginalName(), hash_file('sha256', $file->getPathname())], $files),
        ]));
        if ($key !== null && $existing = (clone $scope)->where('idempotency_key', $key)->first()) {
            return $this->idempotentResult($existing, $fingerprint);
        }
        $this->attachments->verifyUploads($data);

        $written = [];
        try {
            $ticket = DB::transaction(function () use ($customer, $data, $tenantId, $priority, $topic, $key, $fingerprint, $files, $parent, &$written): SupportTicket {
                $orderId = isset($data['order_id']) ? (int) $data['order_id'] : null;
                if ($orderId !== null) {
                    Order::query()->where('tenant_id', $tenantId)->where('user_id', $customer->id)->findOrFail($orderId);
                }
                $assigned = $this->initialAssignee($tenantId, $topic);

                $ticket = SupportTicket::query()->create([
                    'tenant_id' => $tenantId,
                    'order_id' => $orderId,
                    'parent_ticket_id' => $parent?->id,
                    'creator_type' => User::class,
                    'creator_id' => $customer->id,
                    'subject' => $data['subject'],
                    'description' => $data['description'],
                    'status' => Status::SUBMITTED,
                    'priority' => $priority,
                    'topic' => $topic,
                    'assigned_id' => $assigned?->id,
                    'assigned_type' => $assigned === null ? null : TenantAdmin::class,
                    'idempotency_key' => $key,
                    'submission_hash' => $fingerprint,
                    'first_response_due_at' => now()->addHours($this->slaHours($priority, 'first_response')),
                    'resolution_due_at' => now()->addHours($this->slaHours($priority, 'resolution')),
                ]);
                $this->addFiles($ticket, $files, Visibility::PUBLIC, null, $written);
                $created = $this->notifications->record($ticket, $customer, Activity::CREATED);
                if ($assigned !== null) {
                    $this->notifications->record($ticket, null, Activity::ASSIGNED, [
                        'from' => null,
                        'to' => ['id' => $assigned->id, 'type' => 'tenant_admin'],
                        'source' => 'topic',
                    ]);
                }
                $this->notifications->enqueue($ticket, $created, 'created', customer: true, staff: true, exclude: $customer, includeCustomerActor: true);

                if ($parent !== null) {
                    $this->notifications->record($parent, $customer, Activity::FOLLOWED_UP, ['ticket_id' => $ticket->id]);
                }

                return $ticket;
            });
        } catch (UniqueConstraintViolationException $exception) {
            $this->cleanUpAbortedFiles($written);
            $existing = $key === null ? null : (clone $scope)->where('idempotency_key', $key)->first();
            if ($existing !== null) {
                return $this->idempotentResult($existing, $fingerprint);
            }

            throw $exception;
        } catch (\Throwable $exception) {
            $this->cleanUpAbortedFiles($written);

            throw $exception;
        }

        return $this->get($customer, $ticket->id);
    }

    private function initialAssignee(int $tenantId, Topic $topic): ?TenantAdmin
    {
        $configured = config("supportticket.topic_assignees.{$tenantId}.".strtolower($topic->name));
        $id = filter_var($configured, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $staff = $id === false ? null : SupportTicketActors::assignee('tenant_admin', $id, $tenantId);

        return $staff instanceof TenantAdmin && $staff->hasPermission('support-tickets.show')
            && ($staff->hasPermission('support-tickets.reply') || $staff->hasPermission('support-tickets.update')) ? $staff : null;
    }

    public function change(Model $actor, int $id, array $data, string $action): SupportTicket
    {
        abort_unless($actor instanceof Admin || $actor instanceof TenantAdmin || in_array($action, ['reply', 'transition'], true), 403);
        if ($action === 'reply' && ! empty($data['attachments'])) {
            $this->scope($actor)->findOrFail($id);
            $this->attachments->verifyUploads($data);
        }
        $written = [];
        try {
            DB::transaction(function () use ($actor, $id, $data, $action, &$written): void {
                $ticket = $this->scope($actor)->lockForUpdate()->findOrFail($id);
                $this->requireVersion($ticket, $data);

                match ($action) {
                    'reply' => $this->reply($ticket, $actor, $data, $written),
                    'transition' => $this->transition($ticket, $actor, Status::from((int) $data['status']), $data['reason'] ?? null),
                    'assign' => $this->assign($ticket, $actor, $data),
                    'escalate' => $this->escalate($ticket, $actor, $data['reason']),
                    'update' => $this->update($ticket, $actor, $data, $written),
                };
                $ticket->version++;
                $ticket->save();
            });
        } catch (\Throwable $exception) {
            $this->cleanUpAbortedFiles($written);

            throw $exception;
        }

        return $this->get($actor, $id);
    }

    private function update(SupportTicket $ticket, Model $actor, array $data, array &$written): void
    {
        $requestedStatus = isset($data['status']) ? Status::from((int) $data['status']) : null;
        if ($requestedStatus === $ticket->status) {
            $requestedStatus = null;
        }
        if (isset($data['response']) && $data['response'] !== $ticket->response) {
            $this->reply($ticket, $actor, ['body' => $data['response']], $written, $requestedStatus === null);
        }
        if ($requestedStatus !== null) {
            $this->transition($ticket, $actor, $requestedStatus);
        }
        if (isset($data['subject']) && $data['subject'] !== $ticket->subject) {
            $this->notifications->record($ticket, $actor, Activity::SUBJECT_CHANGED, ['from' => $ticket->subject, 'to' => $data['subject']]);
            $ticket->subject = $data['subject'];
        }
        if (isset($data['priority']) && (int) $data['priority'] !== $ticket->priority->value) {
            $priority = Priority::from((int) $data['priority']);
            $this->notifications->record($ticket, $actor, Activity::PRIORITY_CHANGED, ['from' => $ticket->priority->value, 'to' => $priority->value]);
            $ticket->priority = $priority;
            if ($ticket->status->isOpen()) {
                if ($ticket->first_responded_at === null) {
                    $ticket->first_response_due_at = $ticket->created_at->copy()->addHours($this->slaHours($priority, 'first_response'));
                }
                // A priority change may tighten the current due date. It should not erase an overdue commitment.
                $due = now()->addHours($this->slaHours($priority, 'resolution'));
                if ($ticket->resolution_due_at === null || $due->lt($ticket->resolution_due_at)) {
                    $ticket->resolution_due_at = $due;
                }
            }
        }
        if (array_key_exists('assigned_id', $data) || array_key_exists('assigned_type', $data)) {
            $this->assign($ticket, $actor, $data);
        }
    }

    private function reply(SupportTicket $ticket, Model $actor, array $data, array &$written, bool $autoTriage = true): void
    {
        $visibility = $actor instanceof User ? Visibility::PUBLIC : Visibility::from((int) ($data['visibility'] ?? Visibility::PUBLIC->value));
        abort_unless($ticket->status->isOpen() || $visibility === Visibility::INTERNAL, 409, __('supportticket::app.errors.reply-state'));
        $message = $ticket->messages()->create([
            'tenant_id' => $ticket->tenant_id,
            'author_type' => $actor::class,
            'author_id' => $actor->getKey(),
            'body' => $data['body'],
            'visibility' => $visibility,
        ]);
        $this->addFiles($ticket, $data['attachments'] ?? [], $visibility, $message->id, $written);
        $event = $this->notifications->record($ticket, $actor, $visibility === Visibility::PUBLIC ? Activity::PUBLIC_REPLY : Activity::INTERNAL_NOTE,
            ['message_id' => $message->id]);
        if ($visibility === Visibility::INTERNAL) {
            return;
        }

        if ($actor instanceof User) {
            if ($ticket->status === Status::WAITING_ON_CUSTOMER) {
                $this->applyStatus($ticket, $actor, Status::REVIEWING);
            }
            $this->notifications->enqueue($ticket, $event, 'customer_reply', staff: true, exclude: $actor);

            return;
        }

        $this->notifications->recordSlaBreaches($ticket);
        $ticket->response = $data['body'];
        $ticket->first_responded_at ??= now();
        $this->recordReviewer($ticket, $actor);
        if ($autoTriage && $ticket->status === Status::SUBMITTED) {
            $this->applyStatus($ticket, $actor, Status::REVIEWING);
        }
        $this->notifications->enqueue($ticket, $event, 'staff_reply', customer: true);
    }

    private function transition(SupportTicket $ticket, Model $actor, Status $target, ?string $reason = null): void
    {
        $from = $ticket->status;
        if ($from === $target) {
            return;
        }

        $allowed = $from->allowedTransitions($actor instanceof User);
        abort_unless(in_array($target, $allowed, true), 409, __('supportticket::app.errors.transition'));

        $event = $this->applyStatus($ticket, $actor, $target, $reason);
        $this->notifications->enqueue($ticket, $event, 'status_changed', customer: ! ($actor instanceof User), staff: $actor instanceof User, exclude: $actor);
    }

    private function applyStatus(SupportTicket $ticket, Model $actor, Status $target, ?string $reason = null): SupportTicketActivity
    {
        $previous = $ticket->status;
        $this->notifications->recordSlaBreaches($ticket);
        $ticket->status = $target;
        if (! ($actor instanceof User)) {
            $this->recordReviewer($ticket, $actor);
        }
        if ($target === Status::RESOLVED) {
            $ticket->resolved_at = now();
        } elseif ($target === Status::CLOSED) {
            $ticket->closed_at = now();
        } elseif ($target === Status::REVIEWING && $previous === Status::RESOLVED) {
            $ticket->resolved_at = null;
            $ticket->resolution_breached_at = null;
            $ticket->resolution_due_at = now()->addHours($this->slaHours($ticket->priority, 'resolution'));
        }

        return $this->notifications->record($ticket, $actor, Activity::STATUS_CHANGED,
            ['from' => $previous->value, 'to' => $target->value, 'reason' => $reason]);
    }

    private function assign(SupportTicket $ticket, Model $actor, array $data): void
    {
        abort_unless($ticket->status->isOpen(), 409, __('supportticket::app.errors.assignment-state'));
        $id = array_key_exists('assigned_id', $data) ? $data['assigned_id'] : $ticket->assigned_id;
        $type = SupportTicketActors::type($data['assigned_type'] ?? ($actor instanceof TenantAdmin ? 'tenant_admin' : ($ticket->assigned_type ?: 'admin')));
        $assigned = $id === null ? null : SupportTicketActors::assignee($type, (int) $id, $ticket->tenant_id);
        if ($id !== null && ($assigned === null || ! $assigned->hasPermission('support-tickets.show')
            || ($actor instanceof TenantAdmin && ! ($assigned instanceof TenantAdmin)))) {
            throw ValidationException::withMessages(['assigned_id' => __('supportticket::app.errors.assignee')]);
        }

        $before = ['id' => $ticket->assigned_id, 'type' => SupportTicketActors::type($ticket->assigned_type)];
        $after = ['id' => $assigned?->getKey(), 'type' => $type];
        if ($assigned === null) {
            $after['type'] = null;
        }
        if ($before === $after) {
            return;
        }

        $ticket->assigned_id = $assigned?->getKey();
        $ticket->assigned_type = $assigned === null ? null : $assigned::class;
        $event = $this->notifications->record($ticket, $actor, Activity::ASSIGNED, ['from' => $before, 'to' => $after]);
        $this->notifications->enqueue($ticket, $event, 'assigned', staff: true, exclude: $actor);
    }

    private function escalate(SupportTicket $ticket, Model $actor, string $reason): void
    {
        abort_unless($ticket->status->isOpen(), 409, __('supportticket::app.errors.assignment-state'));
        $ticket->escalated_at = now();
        $event = $this->notifications->record($ticket, $actor, Activity::ESCALATED, ['reason' => $reason]);
        $this->notifications->enqueue($ticket, $event, 'escalated', staff: true, platform: true, exclude: $actor);
    }

    private function recordReviewer(SupportTicket $ticket, Model $actor): void
    {
        $ticket->reviewed_by = $actor->getKey();
        $ticket->reviewed_by_type = $actor::class;
        $ticket->reviewed_at = now();
    }

    private function addFiles(SupportTicket $ticket, array $files, Visibility $visibility, ?int $messageId, array &$written): void
    {
        abort_if($files !== [] && $ticket->tenant_id === null, 409, __('supportticket::app.errors.route-first'));
        foreach ($files as $file) {
            $ticket->attachments()->create([
                ...$this->attachments->store($file, $ticket->tenant_id, $ticket->id, $written),
                'tenant_id' => $ticket->tenant_id,
                'support_ticket_message_id' => $messageId,
                'visibility' => $visibility,
            ]);
        }
    }

    private function cleanUpAbortedFiles(array $written): void
    {
        try {
            $orphaned = array_filter($written, fn (array $file): bool => ! SupportTicketAttachment::query()
                ->where('disk', $file['disk'])->where('path', $file['path'])->exists());
            $this->attachments->cleanUp($orphaned);
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    public function download(Model $actor, int $id, ?int $attachmentId): StreamedResponse
    {
        $ticket = $this->scope($actor)->findOrFail($id);
        if ($attachmentId === null) {
            abort_unless(is_string($ticket->image) && str_starts_with($ticket->image, SupportTicket::FILES_DIRECTORY.'/'), 404);

            return $this->attachments->download('s3', $ticket->image, basename($ticket->image));
        }

        $file = $ticket->attachments()->where('tenant_id', $ticket->tenant_id)->findOrFail($attachmentId);
        if ($actor instanceof User) {
            abort_unless($file->visibility === Visibility::PUBLIC, 404);
        }
        if ($file->support_ticket_message_id !== null) {
            $parent = $ticket->messages()->where('tenant_id', $ticket->tenant_id)->findOrFail($file->support_ticket_message_id);
            abort_if($actor instanceof User && $parent->visibility !== Visibility::PUBLIC, 404);
        }

        return $this->attachments->download($file->disk, $file->path, $file->file_name ?: 'attachment');
    }

    public function routeLegacy(Model $actor, int $id, int $tenantId, array $data): SupportTicket
    {
        abort_unless($actor instanceof Admin, 403);
        $this->context->resolve($tenantId, Surface::TENANT_ADMIN);
        DB::transaction(function () use ($actor, $id, $tenantId, $data): void {
            $ticket = $this->scope($actor)->lockForUpdate()->findOrFail($id);
            $this->requireVersion($ticket, $data);
            $evidence = $this->routing->orderEvidence($ticket);
            abort_if($evidence !== null && $evidence['tenant_id'] !== $tenantId, 409, __('supportticket::app.errors.routing-conflict'));
            if ($evidence === null && ($ticket->creator_type !== User::class || ! TenantCustomer::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)->where('user_id', $ticket->creator_id)->exists())) {
                throw ValidationException::withMessages(['tenant_id' => __('supportticket::app.errors.routing-membership')]);
            }
            $this->routing->route($ticket, $tenantId, $actor, $data['reason'], $evidence['order_id'] ?? null);
        });

        return $this->get($actor, $id);
    }

    private function normalizeFilters(array $filters): array
    {
        if (isset($filters['assignedType']) && is_string($filters['assignedType'])) {
            $filters['assignedType'] = match (SupportTicketActors::type($filters['assignedType'])) {
                'admin' => Admin::class,
                'tenant_admin' => TenantAdmin::class,
                default => $filters['assignedType'],
            };
        }

        return $filters;
    }

    public function export(array $filters): BinaryFileResponse
    {
        $filters = $this->normalizeFilters($filters);
        if ($this->tickets->countForExport($filters) > 5000) {
            throw ValidationException::withMessages(['filters' => __('supportticket::app.errors.export-limit')]);
        }

        return Excel::download(new SupportTicketReportExport($filters), 'support_tickets_'.now()->format('Y_m_d_H_i_s').'.xlsx');
    }

    private function scope(Model $actor): Builder
    {
        abort_unless($actor instanceof Admin || $actor instanceof TenantAdmin || $actor instanceof User, 403);

        return $this->tickets->scopedQuery($actor instanceof Admin ? null : $this->tenantId(), $actor instanceof User ? (int) $actor->id : null);
    }

    private function tenantId(): int
    {
        $tenantId = $this->context->id();
        abort_if($tenantId === null, 404);

        return $tenantId;
    }

    private function requireVersion(SupportTicket $ticket, array $data): void
    {
        abort_if(isset($data['version']) && (int) $data['version'] !== $ticket->version, 409, __('supportticket::app.errors.stale'));
    }

    private function normalizeKey(?string $key): ?string
    {
        if ($key === null) {
            return null;
        }
        if (! preg_match('/\A[A-Za-z0-9._:-]{1,128}\z/', $key)) {
            throw ValidationException::withMessages(['idempotency_key' => __('supportticket::app.errors.idempotency-key')]);
        }

        return hash('sha256', $key);
    }

    private function idempotentResult(SupportTicket $ticket, string $fingerprint): SupportTicket
    {
        abort_unless(hash_equals((string) $ticket->submission_hash, $fingerprint), 409, __('supportticket::app.errors.idempotency-conflict'));

        return $this->tickets->detail($ticket, true);
    }

    private function slaHours(Priority $priority, string $clock): int
    {
        return max(1, (int) config("supportticket.sla_hours.{$priority->value}.{$clock}", 24));
    }
}
