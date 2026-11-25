<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\resources;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\SupportTicket\App\Enums\SupportTicketStatus;
use Modules\SupportTicket\App\Models\SupportTicket;
use Modules\SupportTicket\App\Models\SupportTicketAttachment;
use Modules\SupportTicket\App\Support\SupportTicketActors;
use Modules\User\App\Models\User;

abstract class SupportTicketResource extends JsonResource
{
    protected const SURFACE = '';

    public function toArray($request): array
    {
        $staff = static::SURFACE !== 'user';
        $detail = $this->resource->relationLoaded('messages');
        $path = '/api/'.static::SURFACE.'/v1/support-tickets/'.$this->id;
        $assigneeType = SupportTicketActors::type($this->assigned_type);
        $reviewerType = SupportTicketActors::type($this->reviewed_by_type);
        $overdue = $this->status->isOpen() && ($this->resolution_due_at?->lte(now())
            || ($this->first_responded_at === null && $this->first_response_due_at?->lte(now())));
        $attachments = $detail ? $this->attachments->groupBy('support_ticket_message_id') : collect();
        $attachmentResource = fn (SupportTicketAttachment $attachment) => [
            'id' => $attachment->id,
            'file_name' => $attachment->file_name,
            'mime_type' => $attachment->mime_type,
            'size' => $attachment->size,
            'visibility' => $attachment->visibility->value,
            'download_url' => $path.'/attachments/'.$attachment->id,
        ];

        return [
            'id' => $this->id,
            'tenant_id' => $this->when($staff, $this->tenant_id),
            'order_id' => $this->order_id,
            'topic' => $this->topic->value,
            'topic_label' => $this->topic->label(),
            'parent_ticket_id' => $this->parent_ticket_id,
            'subject' => $this->subject,
            'description' => $this->description,
            'image_url' => is_string($this->image) && str_starts_with($this->image, SupportTicket::FILES_DIRECTORY.'/') ? $path.'/image' : null,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'allowed_statuses' => $this->when($detail, fn () => array_map(fn (SupportTicketStatus $status) => $status->value, $this->status->allowedTransitions(! $staff))),
            'priority' => $this->priority->value,
            'priority_label' => $this->priority->label(),
            'response' => $this->response,
            'reviewed_at' => $this->reviewed_at?->toISO8601String(),
            'created_at' => $this->created_at?->toISO8601String(),
            'updated_at' => $this->updated_at?->toISO8601String(),
            'first_response_due_at' => $this->first_response_due_at?->toISO8601String(),
            'resolution_due_at' => $this->resolution_due_at?->toISO8601String(),
            'first_responded_at' => $this->first_responded_at?->toISO8601String(),
            'resolved_at' => $this->resolved_at?->toISO8601String(),
            'closed_at' => $this->closed_at?->toISO8601String(),
            'escalated_at' => $this->when($staff, $this->escalated_at?->toISO8601String()),
            'first_response_breached_at' => $this->when($staff, $this->first_response_breached_at?->toISO8601String()),
            'resolution_breached_at' => $this->when($staff, $this->resolution_breached_at?->toISO8601String()),
            'sla_overdue' => $this->when($staff, (bool) $overdue),
            'version' => $this->version,
            'unread' => $this->when(array_key_exists('unread', $this->resource->getAttributes()), fn () => (bool) $this->unread),
            'latest_message_id' => $this->when($detail, fn () => $this->messages->last()?->id),
            'routing' => $this->when($staff, $this->tenant_id === null ? 'unrouted' : ($assigneeType === 'admin' && $this->assigned_id !== null ? 'platform' : 'tenant')),
            'assigned' => $this->when($staff, $this->assigned_id !== null && $assigneeType !== null ? [
                'id' => $this->assigned_id,
                'type' => $assigneeType,
            ] : null),
            'creator' => $this->when($staff, function (): ?array {
                $actor = $this->actorResource($this->creator_type, $this->creator_id);
                if ($actor !== null && $this->resource->relationLoaded('creator') && $this->creator instanceof User) {
                    $actor['name'] = $this->creator->name;
                }

                return $actor;
            }),
            'reviewed_by' => $this->when($staff, $this->actorResource($reviewerType, $this->reviewed_by)),
            'attachments' => $this->when($detail, fn () => $attachments->get('', collect())->map($attachmentResource)->values()),
            'messages' => $this->when($detail, fn () => $this->messages->map(fn ($message) => [
                'id' => $message->id,
                'body' => $message->body,
                'visibility' => $message->visibility->value,
                'author' => $staff || SupportTicketActors::type($message->author_type) === 'user'
                    ? $this->actorResource($message->author_type, $message->author_id) : ['id' => null, 'type' => 'staff'],
                'created_at' => $message->created_at?->toISO8601String(),
                'attachments' => $attachments->get($message->id, collect())->map($attachmentResource)->values(),
            ])->values()),
            'history' => $this->when($detail && $staff, fn () => $this->activities->map(fn ($activity) => [
                'id' => $activity->id,
                'type' => strtolower($activity->type->name),
                'type_code' => $activity->type->value,
                'actor' => $this->actorResource($activity->actor_type, $activity->actor_id),
                'details' => $activity->details,
                'created_at' => $activity->created_at?->toISO8601String(),
            ])->values()),
        ];
    }

    private function actorResource(?string $type, ?int $id): ?array
    {
        $type = SupportTicketActors::type($type);

        return $type === null || $id === null ? null : ['id' => $id, 'type' => $type];
    }
}
