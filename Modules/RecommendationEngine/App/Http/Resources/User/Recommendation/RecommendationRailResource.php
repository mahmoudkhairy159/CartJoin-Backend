<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Http\Resources\User\Recommendation;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;
use Modules\RecommendationEngine\App\Enums\RecommendationRail;

/**
 * Wraps a served rail Collection into the { rail, products[] } envelope.
 * The RecommendationService already returns shaped product arrays (id, name,
 * slug, price, image, score) after live re-validation, so this resource just
 * namespaces them under the rail key.
 */
class RecommendationRailResource extends JsonResource
{
    public function __construct(
        public readonly Collection $products,
        public readonly RecommendationRail $rail,
    ) {
        parent::__construct($products);
    }

    /**
     * @param  Request  $request
     */
    public function toArray($request): array
    {
        return [
            'rail' => $this->rail->value,
            'rail_key' => $this->rail->name,
            'rail_label' => $this->rail->label(),
            'products' => $this->products->values(),
        ];
    }
}
