<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ServicePolicyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'version' => $this->version, 'policy_hash' => $this->policy_hash,
            'dispatch_hours' => $this->dispatch_hours, 'required_document_types' => $this->required_document_types,
            'required_expiry_types' => $this->required_expiry_types, 'published_at' => $this->published_at?->toIso8601String(),
            'translations' => $this->translations->mapWithKeys(fn ($translation) => [$translation->locale => ['title' => $translation->title, 'body' => $translation->body]])->all()];
    }
}
