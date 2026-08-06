<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Resources\User\Review;

use Illuminate\Http\Resources\Json\JsonResource;

class ProductAnswerResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'question_id' => $this->question_id,
            'responder_type' => $this->responder_type,
            'responder_id' => $this->responder_id,
            'answer' => $this->answer,
            'is_official' => (bool) $this->is_official,
            'helpful_count' => (int) $this->helpful_count,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
