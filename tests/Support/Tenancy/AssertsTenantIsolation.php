<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Database\Eloquent\Model;
use Modules\Tenant\App\Models\Tenant;

trait AssertsTenantIsolation
{
    /**
     * @param  class-string<Model>  $modelClass
     */
    protected function assertTenantCanOnlyFindOwnModel(
        string $modelClass,
        Tenant $tenant,
        Model $own,
        Model $foreign,
    ): void {
        app(TenantContextInterface::class)->run(
            $tenant,
            Surface::CONSOLE,
            Origin::UNIT_OF_WORK,
            function () use ($modelClass, $own, $foreign): void {
                self::assertNotNull($modelClass::query()->find($own->getKey()));
                self::assertNull($modelClass::query()->find($foreign->getKey()));
            },
        );
    }
}
