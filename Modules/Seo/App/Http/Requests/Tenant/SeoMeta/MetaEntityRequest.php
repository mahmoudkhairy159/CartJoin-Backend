<?php

declare(strict_types=1);

namespace Modules\Seo\App\Http\Requests\Tenant\SeoMeta;

use App\Contracts\Tenancy\TenantContextInterface;
use Modules\BaseModule\App\Http\Requests\ListQueryRequest;
use Modules\Seo\App\Contracts\SeoServiceInterface;
use Modules\Seo\App\Enums\SeoEntityType;

abstract class MetaEntityRequest extends ListQueryRequest
{
    public function authorize(): bool
    {
        $type = $this->entityType();
        $tenantId = $this->tenantId();
        $id = $this->route('entityId');
        if ($id !== null) {
            abort_unless(app(SeoServiceInterface::class)->hasMetaEntity($type, (int) $id, $tenantId), 404, __('basemodule::app.not-found'));
        }

        return true;
    }

    public function entityType(): SeoEntityType
    {
        return SeoEntityType::fromSlug((string) $this->route('entityType'))
            ?? abort(404, __('seo::app.errors.invalid-entity-type'));
    }

    public function tenantId(): int
    {
        return app(TenantContextInterface::class)->id() ?? abort(404);
    }
}
