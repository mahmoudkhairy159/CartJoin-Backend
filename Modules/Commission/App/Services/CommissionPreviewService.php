<?php

declare(strict_types=1);

namespace Modules\Commission\App\Services;

use Carbon\CarbonImmutable;
use Modules\Commission\App\Builders\CommissionBaseBuilder;
use Modules\Commission\App\Calculators\CommissionCalculator;
use Modules\Commission\App\Contracts\CommissionPreviewServiceInterface;
use Modules\Commission\App\Resolvers\CommissionRuleResolver;

/**
 * Reuses the same resolver/builder/calculator as production capture logic.
 * The response is flagged non-binding — actual commission is calculated from
 * frozen order-item snapshots.
 */
final class CommissionPreviewService implements CommissionPreviewServiceInterface
{
    public function __construct(
        private readonly CommissionRuleResolver $resolver,
        private readonly CommissionBaseBuilder $baseBuilder,
        private readonly CommissionCalculator $calculator,
    ) {}

    /**
     * @param  array{amount:string, tax_amount?:string, quantity?:int, product_id?:int, category_id?:int, currency_id?:int, shipping_share?:string, as_of?:string}  $input
     * @return array<string, mixed>
     */
    public function preview(int $tenantId, int $vendorId, array $input): array
    {
        $productId = isset($input['product_id']) ? (int) $input['product_id'] : null;
        $categoryId = isset($input['category_id']) ? (int) $input['category_id'] : null;
        $currencyId = isset($input['currency_id']) ? (int) $input['currency_id'] : null;
        $asOf = isset($input['as_of']) ? CarbonImmutable::parse($input['as_of']) : null;

        $rate = $this->resolver->resolve($tenantId, $vendorId, $productId, $categoryId, $currencyId, $asOf);

        $base = $this->baseBuilder->build(
            lineTotal: (string) ($input['amount'] ?? '0.00'),
            taxAmount: (string) ($input['tax_amount'] ?? '0.00'),
            quantity: (int) ($input['quantity'] ?? 1),
            shippingShare: isset($input['shipping_share']) ? (string) $input['shipping_share'] : null,
            tenantId: $tenantId,
        );

        $calculated = $this->calculator->calculate($rate, $base, $currencyId ?? 1);

        return [
            'resolution' => $rate->toArray(),
            'base' => $base->toArray(),
            'commission' => $calculated->toArray(),
            'non_binding' => true,
            'message' => __('commission::app.commissions.preview-non-binding'),
        ];
    }
}
