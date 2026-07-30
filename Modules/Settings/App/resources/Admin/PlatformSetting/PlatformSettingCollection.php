<?php

declare(strict_types=1);

namespace Modules\Settings\App\resources\Admin\PlatformSetting;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;

class PlatformSettingCollection extends ResourceCollection
{
    public $collects = PlatformSettingResource::class;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'settings' => $this->collection,
        ];
    }
}
