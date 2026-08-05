<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Resources\Tenant\SettlementSetting;

use Illuminate\Http\Resources\Json\ResourceCollection;

class SettlementSettingCollection extends ResourceCollection
{
    public $collects = SettlementSettingResource::class;

    public function toArray($request): array
    {
        return [
            'data' => $this->collection,
            'meta' => [
                'current_page' => $this->currentPage(),
                'last_page' => $this->lastPage(),
                'per_page' => $this->perPage(),
                'total' => $this->total(),
            ],
        ];
    }
}
