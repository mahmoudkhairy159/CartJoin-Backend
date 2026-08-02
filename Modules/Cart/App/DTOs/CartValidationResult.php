<?php

declare(strict_types=1);

namespace Modules\Cart\App\DTOs;

/**
 * Pre-checkout readiness result. `issues` carries per-line problem codes
 * (variant-deleted / variant-inactive / product-inactive /
 *  product-cross-tenant / insufficient-stock).
 *
 * The first four codes are computed by CartItem::issues() (static model
 * state). The `insufficient-stock` code is injected by the service layer
 * (CartService::validate()) which resolves the Inventory port — the model
 * must not resolve services from the container.
 *
 * `ready` is true only when there are no blocking issues.
 * Surfaced read-only at the cart layer; the Order module will enforce it at checkout.
 */
final readonly class CartValidationResult
{
    /**
     * @param  array<int, array{item_id: int, code: string}>  $issues
     */
    public function __construct(
        public array $issues,
        public bool $ready,
    ) {}

    /**
     * @param  array<int, array{item_id: int, code: string}>  $issues
     */
    public static function fromIssues(array $issues): self
    {
        return new self($issues, empty($issues));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'ready' => $this->ready,
            'issues' => $this->issues,
        ];
    }
}
