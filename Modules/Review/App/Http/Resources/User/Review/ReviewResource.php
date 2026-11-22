<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Resources\User\Review;

use Illuminate\Http\Resources\Json\JsonResource;

class ReviewResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            // Display-only references — emitted only when the serving
            // controller eager-loads `product` (translatable, loaded whole) /
            // `user`; otherwise the client falls back to the plain id.
            'product_name' => $this->whenLoaded('product', fn () => $this->product?->name),
            'user_name' => $this->whenLoaded('user', fn () => $this->user?->name),
            'user_id' => $this->user_id,
            'rating' => $this->rating,
            'title' => $this->title,
            'body' => $this->body,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'revision' => $this->revision,
            'is_verified_purchase' => (bool) $this->is_verified_purchase,
            'helpful_count' => (int) $this->helpful_count,
            'images' => ReviewImageResource::collection($this->whenLoaded('images')),
            'responses' => ReviewResponseResource::collection($this->whenLoaded('responses')),
            'moderation_history' => $this->whenLoaded('moderationHistory', fn () => $this->moderationHistory->map(fn ($event) => [
                'action' => $event->action->label(),
                'previous_status' => $event->previous_status?->value,
                'status' => $event->status?->value,
                'actor_type' => $event->actor_type === null ? null : class_basename($event->actor_type),
                'actor_id' => $event->actor_id,
                'reason' => $event->reason,
                'revision' => $event->revision,
                'created_at' => $event->created_at?->toISOString(),
            ])->values()),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
