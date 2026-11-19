<?php

declare(strict_types=1);

namespace Modules\PriceList\App\resources\Tenant\PriceList;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\PriceList\App\Support\PriceListTierWriteRules;

final class PriceListCsvRunResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'status' => strtolower($this->status->name),
            'draft_id' => (int) $this->price_list_version_id,
            'draft_revision' => $this->draft_revision,
            'row_count' => $this->row_count ?? 0,
            'error_count' => $this->error_count ?? 0,
            'errors' => array_map(static fn (array $error): array => [
                'row' => $error['row'],
                'message' => __('pricelist::csv.errors.'.$error['code'], ['max' => PriceListTierWriteRules::MAX_QUANTITY]),
            ], $this->errors ?? []),
            'applied_revision' => $this->applied_revision,
            'expires_at' => $this->expires_at?->toIso8601String(),
        ];
    }
}
