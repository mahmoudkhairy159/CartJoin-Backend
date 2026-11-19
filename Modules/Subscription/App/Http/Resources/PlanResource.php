<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Subscription\App\Support\PackageFeatureCatalog;

final class PlanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $featureKeys = $this->effectiveFeatureKeys();

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'package_key' => $this->packageKey(),
            'version' => $this->version,
            'name' => $this->name,
            'description' => $this->description,
            'translations' => $this->getTranslationsArray(),
            'billing_cycle' => $this->billing_cycle->value,
            'currency_code' => $this->currency_code,
            'price' => $this->price,
            'trial_days' => (int) $this->trial_days,
            'grace_days' => (int) $this->grace_days,
            'max_products' => $this->max_products,
            'max_vendors' => $this->max_vendors,
            'max_staff' => $this->max_staff,
            'marketplace_enabled' => $this->marketplace_enabled,
            'feature_keys' => $featureKeys,
            'feature_details' => PackageFeatureCatalog::definitions($featureKeys),
            'feature_catalog_version' => $this->feature_catalog_version ?? 1,
            'is_published' => $this->is_published,
            'is_active' => $this->is_active,
            'is_test' => $this->is_test,
            'is_acquirable' => $this->isAcquirable(),
        ];
    }
}
