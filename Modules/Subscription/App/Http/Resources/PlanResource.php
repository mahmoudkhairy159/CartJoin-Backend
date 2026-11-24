<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Subscription\App\Support\PackageFeatureCatalog;
use Modules\Subscription\App\Support\SubscriptionAmounts;

class PlanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [...$this->catalogFields(),
            'slug' => $this->slug, 'draft_revision' => (int) $this->draft_revision,
            'published_at' => $this->published_at, 'retired_at' => $this->retired_at,
            'feature_catalog_version' => $this->feature_catalog_version ?? 1,
            'is_published' => $this->is_published,
            'is_active' => $this->is_active,
            'is_acquirable' => $this->isAcquirable(),
        ];
    }

    protected function catalogFields(): array
    {
        $featureKeys = $this->effectiveFeatureKeys();

        return [
            'id' => $this->id,
            'package_key' => $this->packageKey(),
            'version' => $this->version,
            'name' => $this->name,
            'description' => $this->description,
            'translations' => $this->getTranslationsArray(),
            'billing_cycle' => $this->billing_cycle->value,
            'currency_code' => $this->currency_code,
            'price' => $this->price,
            'checkout_price' => SubscriptionAmounts::calculate($this->price, (bool) $this->is_test)['total'],
            'trial_days' => (int) $this->trial_days,
            'grace_days' => (int) $this->grace_days,
            'max_products' => $this->max_products,
            'max_vendors' => $this->max_vendors,
            'max_staff' => $this->max_staff,
            'max_branches' => $this->max_branches,
            'max_orders' => $this->max_orders,
            'marketplace_enabled' => $this->marketplace_enabled,
            'feature_keys' => $featureKeys,
            'feature_details' => $this->featureDetails($featureKeys),
            'is_test' => $this->is_test,
        ];
    }

    protected function featureDetails(array $featureKeys): array
    {
        return PackageFeatureCatalog::definitions($featureKeys);
    }
}
