<?php

declare(strict_types=1);

namespace Modules\Commission\App\Exceptions;

class InvalidTenantRelationshipException extends CommissionConfigurationException
{
    public static function for(string $model, int $id): self
    {
        return new self(
            __('commission::app.errors.invalid-tenant-relationship', ['model' => $model])
            .' ['.$model.'='.$id.']'
        );
    }
}
