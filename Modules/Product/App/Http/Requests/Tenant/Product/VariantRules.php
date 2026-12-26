<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Requests\Tenant\Product;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

final class VariantRules
{
    public static function attributeValue(): Exists
    {
        $tenantId = app(TenantContextInterface::class)->id() ?? throw new TenantContextMissing(self::class);

        // The presence verifier uses the query builder, so resolve ownership through a subquery.
        return Rule::exists('attribute_values', 'id')->where(fn (Builder $values) => $values->whereIn(
            'attribute_id',
            fn (Builder $attributes) => $attributes->select('id')->from('attributes')->where('tenant_id', $tenantId),
        ));
    }
}
