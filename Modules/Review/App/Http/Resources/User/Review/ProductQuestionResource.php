<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Resources\User\Review;

use Illuminate\Http\Resources\Json\JsonResource;

class ProductQuestionResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'user_id' => $this->user_id,
            'question' => $this->question,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'answers' => ProductAnswerResource::collection($this->whenLoaded('answers')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
