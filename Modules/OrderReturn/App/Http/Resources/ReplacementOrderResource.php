<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\OrderReturn\App\Models\ReturnRequest;

final class ReplacementOrderResource extends JsonResource
{
    public static function forReturn(ReturnRequest $return): ?self
    {
        $replacement = $return->retainedReplacement();

        return $replacement === null ? null : new self($replacement);
    }

    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'order_number' => $this->order_number,
            'status' => $this->status->value,
            'shipping_status' => $this->shipping_status->value,
        ];
    }
}
