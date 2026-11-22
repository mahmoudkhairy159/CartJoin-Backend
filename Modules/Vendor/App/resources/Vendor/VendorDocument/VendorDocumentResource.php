<?php

declare(strict_types=1);

namespace Modules\Vendor\App\resources\Vendor\VendorDocument;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Self-service resource for the vendor portal (vendor-api guard). `status` is
 * read-only here (the vendor cannot mutate it); it is included so the vendor
 * can see the verification outcome of its uploads.
 */
class VendorDocumentResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'vendor_id' => $this->vendor_id,
            'type' => $this->type,
            'status' => $this->status,
            'expires_on' => $this->expires_on?->toDateString(),
            'is_expired' => $this->resource->isExpired(),
            'expires_soon' => $this->resource->expiresSoon(),
            'path' => null,
            'has_file' => filled($this->path),
            'url' => $request->routeIs('vendor-api.vendor-documents.show') ? $this->url : null,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
