<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Models\Concerns\BelongsToCurrentTenant;
use App\Models\Concerns\ImmutableTenantAssignment;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SplFileInfo;
use Tests\TestCase;

final class FinancialImmutabilityTest extends TestCase
{
    public function test_every_financial_model_is_scoped_and_immutable(): void
    {
        $modules = ['Commission', 'GiftCard', 'Loyalty', 'Order', 'Payment', 'Refund', 'SettlementPayout', 'Wallet'];
        $immutable = 0;

        foreach ($modules as $module) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path("Modules/{$module}/App/Models")));
            foreach ($iterator as $file) {
                if (! $file instanceof SplFileInfo || ! $file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }

                $source = (string) file_get_contents($file->getPathname());
                if (! str_contains($source, 'ImmutableTenantAssignment')) {
                    continue;
                }

                $class = "Modules\\{$module}\\App\\Models\\{$file->getBasename('.php')}";
                $traits = class_uses_recursive(new ReflectionClass($class)->getName());
                self::assertContains(ImmutableTenantAssignment::class, $traits, $class);
                self::assertContains(BelongsToCurrentTenant::class, $traits, $class);
                $this->assertTenantReassignmentFails(new $class, $class);
                $immutable++;
            }
        }

        self::assertGreaterThanOrEqual(25, $immutable, 'Expected financial ownership guards on the complete T-FIN set.');
    }

    private function assertTenantReassignmentFails(Model $model, string $class): void
    {
        $model->setRawAttributes(['tenant_id' => 1], true);
        $model->setAttribute('tenant_id', 2);

        $fireModelEvent = new \ReflectionMethod($model, 'fireModelEvent');

        try {
            $fireModelEvent->invoke($model, 'updating');
            self::fail("{$class} allowed tenant_id reassignment.");
        } catch (DomainException $exception) {
            self::assertSame('A financial record cannot change tenant ownership.', $exception->getMessage(), $class);
        }
    }
}
