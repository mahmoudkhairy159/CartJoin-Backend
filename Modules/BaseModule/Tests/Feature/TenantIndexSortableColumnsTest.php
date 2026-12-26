<?php

declare(strict_types=1);

namespace Modules\BaseModule\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\SupportTicket\App\Http\Controllers\Tenant\SupportTicketController;
use Modules\SupportTicket\App\Models\SupportTicket;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Every value a tenant controller returns from `indexSortableColumns()` must
 * be a real column on the backing model's own table. `indexSortBy()` only
 * whitelists — it does not validate — so a typo here would surface as a SQL
 * error on the first `?sortBy=` request rather than at test time. Translated
 * attributes live on a `*_translations` table and are deliberately excluded
 * from this allowlist; the repository sorts them through a subquery only when
 * they are listed, and no tenant controller lists any.
 */
class TenantIndexSortableColumnsTest extends TestCase
{
    use RefreshDatabase;

    private const BASE_COLUMNS = ['id', 'created_at', 'updated_at'];

    /**
     * @return array<string, array{class-string<BaseController>}>
     */
    public static function tenantControllers(): array
    {
        $root = dirname(__DIR__, 4).DIRECTORY_SEPARATOR.'Modules';
        $cases = [];

        foreach (glob($root.'/*/App/Http/Controllers/Tenant/*.php') ?: [] as $file) {
            $module = basename(dirname($file, 5));
            $class = "Modules\\{$module}\\App\\Http\\Controllers\\Tenant\\".basename($file, '.php');
            if (! is_subclass_of($class, BaseController::class)) {
                continue;
            }
            $cases[$class] = [$class];
        }

        ksort($cases);

        return $cases;
    }

    public function test_it_discovers_every_tenant_base_controller(): void
    {
        $this->assertCount(35, self::tenantControllers());
        $this->assertArrayNotHasKey(SupportTicketController::class, self::tenantControllers());
    }

    public function test_support_ticket_search_sorts_only_on_columns_in_its_own_table(): void
    {
        // The dedicated ticket controller aliases a different parent as BaseController.
        $columns = SupportTicket::SORTABLE_COLUMNS;
        $this->assertSame(array_values(array_unique($columns)), $columns);
        foreach (self::BASE_COLUMNS as $base) {
            $this->assertContains($base, $columns);
        }
        foreach ($columns as $column) {
            $this->assertTrue(Schema::hasColumn((new SupportTicket)->getTable(), $column), $column);
        }
    }

    /**
     * @param  class-string<BaseController>  $controller
     */
    #[DataProvider("tenantControllers")]
    public function test_sortable_columns_exist_on_the_model_table(string $controller): void
    {
        $instance = app()->make($controller);
        $this->assertInstanceOf(BaseController::class, $instance);

        $columns = $this->invokeProtected($instance, 'indexSortableColumns');
        $this->assertIsArray($columns);
        $this->assertSame(array_values($columns), $columns, "$controller::indexSortableColumns() must be a list");
        $this->assertSame(array_unique($columns), $columns, "$controller::indexSortableColumns() has duplicates");

        foreach (self::BASE_COLUMNS as $base) {
            $this->assertContains($base, $columns, "$controller dropped base sortable column '$base'");
        }

        $table = $this->tableFor($instance);
        $translated = $this->translatedAttributesFor($instance);

        foreach ($columns as $column) {
            $this->assertIsString($column);

            // The base allowlist is BaseController's contract, not the
            // controller's: `attribute_values` carries no timestamps, so the
            // inherited created_at/updated_at are not columns there. Only the
            // columns each controller adds are pinned to its own table.
            if (in_array($column, self::BASE_COLUMNS, true)) {
                continue;
            }

            $this->assertNotContains(
                $column,
                $translated,
                "$controller lists translated attribute '$column'; it is not a column on '$table'"
            );
            $this->assertTrue(
                Schema::hasColumn($table, $column),
                "$controller::indexSortableColumns() lists '$column' which is not a column on '$table'"
            );
        }
    }

    private function tableFor(BaseController $controller): string
    {
        return $this->modelFor($controller)->getTable();
    }

    /**
     * @return list<string>
     */
    private function translatedAttributesFor(BaseController $controller): array
    {
        $model = $this->modelFor($controller);

        return property_exists($model, 'translatedAttributes')
            ? array_values((array) $model->translatedAttributes)
            : [];
    }

    private function modelFor(BaseController $controller): \Illuminate\Database\Eloquent\Model
    {
        $service = $this->invokeProtected($controller, 'getService');
        $this->assertInstanceOf(BaseService::class, $service, get_class($controller).' service must extend BaseService');

        $repository = $this->invokeProtected($service, 'getRepository');
        $this->assertInstanceOf(CustomBaseRepository::class, $repository);

        $modelClass = $repository->model();

        return new $modelClass();
    }

    private function invokeProtected(object $target, string $method): mixed
    {
        $reflection = new ReflectionMethod($target, $method);
        $reflection->setAccessible(true);

        return $reflection->invoke($target);
    }
}
