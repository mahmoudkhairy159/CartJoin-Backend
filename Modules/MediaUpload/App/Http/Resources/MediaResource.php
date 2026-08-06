<?php

declare(strict_types=1);

namespace Modules\MediaUpload\App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MediaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'vendor_id' => $this->vendor_id,
            'disk' => $this->disk,
            'path' => $this->path,
            'mime_type' => $this->mime_type,
            'size' => $this->size,
            'status' => $this->status?->name,
            'variants' => $this->variants ?? [],
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
