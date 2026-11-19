<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Currency\App\Contracts\CurrencyServiceInterface;
use Modules\Currency\App\Support\CatalogCurrency;
use Modules\PriceList\App\Contracts\PriceListResolverInterface;
use Modules\PriceList\App\Contracts\ContractCatalogInterface;
use Modules\PriceList\App\Contracts\VendorPriceListAgreementInterface;
use Modules\PriceList\App\DTOs\ContractBuyer;
use Modules\PriceList\App\Contracts\PriceListServiceInterface;
use Modules\PriceList\App\Contracts\PriceListVersionServiceInterface;
use Modules\PriceList\App\Enums\PriceListAudience;
use Modules\PriceList\App\Services\PriceListPolicy;
use Modules\Pricing\App\Contracts\PriceResolverInterface;
use Modules\Pricing\App\Contracts\StaffPriceListPreviewInterface;
use Modules\Pricing\App\DTOs\PriceContext;
use Modules\Pricing\App\DTOs\PriceQuote;
use Modules\Product\App\Contracts\SellableVariantReadInterface;

final readonly class StaffPriceListPreviewService implements StaffPriceListPreviewInterface
{
    public function __construct(
        private PriceListVersionServiceInterface $versions,
        private PriceListServiceInterface $lists,
        private PriceListResolverInterface $listPrices,
        private PriceListPolicy $policy,
        private PriceResolverInterface $pricing,
        private CurrencyServiceInterface $currencies,
        private SellableVariantReadInterface $variants,
        private ContractCatalogInterface $catalog,
        private VendorPriceListAgreementInterface $agreements,
    ) {}

    public function preview(int $tenantId, int $listId, array $input): array
    {
        $at = isset($input['evaluated_at']) ? CarbonImmutable::parse($input['evaluated_at']) : CarbonImmutable::now();
        $versionId = isset($input['version_id']) ? (int) $input['version_id'] : null;
        $version = $this->versions->versionForPreview($listId, $versionId, $at);
        $list = $version ?? $this->lists->findOneById($listId);
        $variantId = (int) $input['variant_id'];
        $buyerId = (int) $input['customer_id'];
        $buyer = $this->catalog->buyer($tenantId, $buyerId, isset($input['channel_id']) ? (int) $input['channel_id'] : null);
        $quantity = (int) $input['quantity'];
        $currency = $this->currencies->findOneById((int) $input['currency_id']);
        $vendors = $this->variants->sellableVendors($tenantId, [$variantId], requirePositiveBasePrice: false);
        if ((int) $list->tenant_id !== $tenantId || ! $currency->is_active
            || ! array_key_exists($variantId, $vendors) || ! $this->customerExists($tenantId, $buyerId)) {
            throw new ModelNotFoundException;
        }

        $code = (string) $currency->code;
        $preferredCode = (string) config('cart.default_currency', 'USD');
        $baseCode = $this->currencies->findDefault($preferredCode)?->code ?? $preferredCode;
        $conversion = $code === $baseCode ? null : CatalogCurrency::between($baseCode, (int) $currency->id);
        if ($code !== $baseCode && $conversion === null) {
            throw ValidationException::withMessages(['currency_id' => __('pricing::app.preview.currency-unavailable')]);
        }
        $live = $this->quote($tenantId, $buyerId, $vendors[$variantId], $code, $quantity, $at, $conversion, $variantId, $buyer);
        $proposed = $live;
        $approvalPending = false;

        if ($versionId !== null) {
            $selection = $this->listPrices->resolveForPreview($variantId, $tenantId, $code, $buyerId, $quantity, $at, $listId, $versionId, $buyer);
            if ($version->published_at === null && $selection?->versionId === $versionId && $vendors[$variantId] !== null) {
                $agreement = $this->agreements->preview($version, $variantId);
                if ($agreement !== null && $agreement['vendor_id'] === $vendors[$variantId]) {
                    $selection = $selection->withVendorAgreement($agreement);
                } else {
                    $approvalPending = $this->catalog->enabled($tenantId);
                }
            }
            $proposed = $this->quote($tenantId, $buyerId, $vendors[$variantId], $code, $quantity, $at, $conversion, $variantId, $buyer,
                $selection ? [$variantId => $selection] : []);
        }

        $unpublishedState = $version === null ? $this->versions->unpublishedStateForPreview($listId, $at) : null;
        $reason = ($proposed->source['resolved'] ?? true) === false ? 'assortment_unavailable'
            : ($approvalPending ? 'vendor_approval_required' : ($unpublishedState
                ?? $this->reason($list, $listId, $version?->id, $buyerId, $variantId, $quantity, (int) $currency->id, $vendors[$variantId], $at, $proposed, $buyer)));
        $snapshot = $proposed->priceListSnapshot();

        return [
            'price_list_id' => $listId,
            'version_id' => $version?->id,
            'currency' => $code,
            'evaluated_at' => $at->toISOString(),
            'quantity' => $quantity,
            'live_unit_amount' => ($live->source['resolved'] ?? true) ? bcdiv($live->gross->amount, (string) $quantity, 2) : null,
            'preview_unit_amount' => ($proposed->source['resolved'] ?? true) ? bcdiv($proposed->gross->amount, (string) $quantity, 2) : null,
            'buyer_company_id' => $buyer->companyId,
            'buyer_location_id' => $buyer->locationId,
            'channel_id' => $buyer->channelId,
            'eligible' => in_array($reason, ['applied', 'better_flash_price', 'other_list_wins'], true),
            'reason' => $reason,
            'matched_min_quantity' => ($snapshot['price_list_id'] ?? null) === $listId ? $snapshot['minimum_quantity'] : null,
        ];
    }

    private function quote(int $tenantId, int $buyerId, ?int $vendorId, string $currency, int $quantity, CarbonImmutable $at,
        ?CatalogCurrency $conversion, int $variantId, ContractBuyer $buyer, ?array $lists = null): PriceQuote
    {
        return $this->pricing->forDisplay(new PriceContext(
            tenantId: $tenantId,
            userId: $buyerId,
            vendorId: $vendorId,
            currency: $currency,
            quantity: $quantity,
            evaluatedAt: $at,
            catalogCurrency: $conversion,
            preloadedPriceListPrices: $lists,
            contractBuyer: $buyer,
        ), $variantId);
    }

    private function reason(Model $list, int $listId, ?int $versionId, int $buyerId, int $variantId, int $quantity,
        int $currencyId, ?int $vendorId, CarbonImmutable $at, PriceQuote $quote, ContractBuyer $buyer): string
    {
        $state = $this->policy->effectiveState($list, $at);
        if ($state !== 'live') {
            return $state;
        }
        if ((int) $list->currency_id !== $currencyId) {
            return 'currency_mismatch';
        }
        if (! $buyer->matches($list->company_id, $list->location_id, $list->channel_id)) {
            return 'assignment_mismatch';
        }
        if ($list->audience_type === PriceListAudience::CUSTOMER_GROUP
            && ! $this->listPrices->buyerBelongsToGroup((int) $list->tenant_id, $buyerId, (int) $list->user_group_id)) {
            return 'audience_mismatch';
        }

        $rows = $list->items()->where('variant_id', $variantId);
        if ($versionId === null || $vendorId !== null || $list->percentage_adjustment === null) {
            $rows->whereNotNull('price');
        }
        $minimum = $rows->selectRaw('MIN(COALESCE(min_quantity, 1)) as threshold')->first()?->threshold;
        if ($minimum === null) {
            return 'no_variant_price';
        }
        if ((int) $minimum > $quantity) {
            return 'minimum_quantity';
        }

        if (($quote->priceListSnapshot()['price_list_id'] ?? null) !== $listId) {
            return 'other_list_wins';
        }

        return ($quote->source['flash_sale']['applied'] ?? false) ? 'better_flash_price' : 'applied';
    }

    private function customerExists(int $tenantId, int $buyerId): bool
    {
        return DB::table('tenant_customers')->join('users', 'users.id', '=', 'tenant_customers.user_id')
            ->where('tenant_customers.tenant_id', $tenantId)->where('tenant_customers.user_id', $buyerId)
            ->where('tenant_customers.is_active', 1)->where('tenant_customers.blocked', 0)
            ->where('users.is_guest', 0)->where('users.is_active', 1)->where('users.blocked', 0)
            ->whereNull('users.deleted_by_user_at')->exists();
    }
}
