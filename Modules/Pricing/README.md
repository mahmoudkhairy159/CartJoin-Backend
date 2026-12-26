# Pricing

## Quote resolution

The display path checks the store, active variant, published parent product, seller and buyer catalog access before calculating base and flash prices. Cart quotes preserve the existing exception for active store-owned products without a publication date. Scheduled products and unpublished seller products remain unavailable. Eligible cart quotes then apply promotions, coupon eligibility and tax. An unavailable product returns zero amounts with `source.resolved` set to `false` and skips later stages. Callers must treat that result as unavailable.

`ProductPriceRepositoryInterface` provides scoped quote reads and inherits the shared CRUD contract for price administration. Its tier lookup honors the evaluation time, minimum quantity and seller tier setting. The base stage still decides precedence among buyer price lists, seller tiers, store tiers and the variant price. `ProductPriceScopeRepositoryInterface` locks the approved seller relationship and validates ownership during writes.

PriceList owns the audience, contract restrictions, customer eligibility and preview thresholds. Staff preview and checkout use those same service contracts. Internal price list snapshots retain the matched minimum quantity, revision, currency and seller agreement when applicable.

## Regression coverage

`PriceResolverPipelineTest` covers base and flash pricing, wrong-store parents, paused variants, unpublished products and unavailable cart inputs. `PriceResolverFullPipelineTest` covers discount and tax order. Run the Pricing, PriceList, Cart, FlashSale and Invoice suites against isolated test data when changing a pricing stage.
