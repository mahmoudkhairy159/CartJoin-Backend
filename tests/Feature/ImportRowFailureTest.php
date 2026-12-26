<?php

declare(strict_types=1);

namespace Tests\Feature;

use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Modules\Admin\App\Imports\AdminsImport;
use Modules\Admin\App\Imports\AdminsImportPreview;
use Modules\Tenant\App\Exceptions\TenantLifecycleConflict;
use Modules\Tenant\App\Imports\TenantBranchesImport;
use Modules\Tenant\App\Imports\TenantBranchesImportPreview;
use Modules\Tenant\App\Imports\TenantsImport;
use Modules\Tenant\App\Imports\TenantsImportPreview;
use Modules\Vendor\App\Imports\VendorsImport;
use Modules\Vendor\App\Imports\VendorsImportPreview;
use Modules\VendorAdmin\App\Exceptions\VendorAdminPrivilegeDeniedException;
use Modules\VendorAdmin\App\Imports\VendorAdminsImport;
use Modules\VendorAdmin\App\Imports\VendorAdminsImportPreview;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

final class ImportRowFailureTest extends TestCase
{
    public static function importers(): iterable
    {
        foreach ([
            AdminsImport::class => AdminsImportPreview::class,
            TenantsImport::class => TenantsImportPreview::class,
            TenantBranchesImport::class => TenantBranchesImportPreview::class,
            VendorsImport::class => VendorsImportPreview::class,
            VendorAdminsImport::class => VendorAdminsImportPreview::class,
        ] as $import => $preview) {
            yield $import => [$import, false];
            yield $preview => [$preview, true];
        }
    }

    #[DataProvider('importers')]
    public function test_unexpected_failures_keep_row_numbers_and_redact_diagnostics(string $class, bool $preview): void
    {
        Log::spy();
        $import = new $class;
        $row = $this->unreadableRow(new RuntimeException('private driver diagnostics'));
        $import->collection(collect([collect(), $row, collect()]));

        $stats = $import->getStats();
        $this->assertSame(3, $stats['total']);
        $this->assertSame(2, $stats['skipped_empty']);
        $this->assertSame(1, $stats['failed']);
        $this->assertCount(1, $stats['errors']);
        $failure = $stats['errors'][0];
        $this->assertSame(3, $failure['row']);
        $this->assertSame(['general' => [__('basemodule::app.something-went-wrong')]], $failure['errors']);
        $this->assertSame('Example', $failure['data']['name']);
        $this->assertSame('[redacted]', strtolower($failure['data']['password']));
        $this->assertSame('[redacted]', strtolower($failure['data']['password_confirmation']));

        if ($preview) {
            Log::shouldNotHaveReceived('warning');
            Log::shouldNotHaveReceived('info');
        } else {
            Log::shouldHaveReceived('info')->once()->withArgs(
                fn (string $message, array $context) => $context['chunk_size'] === 3
                    && $context['stats']['failed'] === 1
                    && ! array_key_exists('errors', $context['stats'])
            );
            Log::shouldHaveReceived('warning')->once()->withArgs(
                fn (string $message, array $context) => $context === ['row' => 3, 'exception_type' => RuntimeException::class]
            );
        }
    }

    public function test_domain_rejections_keep_their_public_messages(): void
    {
        $lifecycle = new TenantLifecycleConflict('lifecycle_command_required');
        $privilege = new VendorAdminPrivilegeDeniedException(__('vendoradmin::app.vendor.vendor_staff.privilege-actor-required'));
        foreach ([[new TenantsImportPreview, $lifecycle], [new VendorAdminsImportPreview, $privilege]] as [$import, $reason]) {
            $import->collection(collect([$this->unreadableRow($reason)]));
            $this->assertSame([$reason->getMessage()], $import->getStats()['errors'][0]['errors']['general']);
        }
    }

    private function unreadableRow(Exception $exception): Collection
    {
        $row = new class(['name' => 'Example', 'password' => 'private', 'password_confirmation' => 'private']) extends Collection
        {
            public Exception $failure;

            public function get($key, $default = null): never
            {
                throw $this->failure;
            }
        };
        $row->failure = $exception;

        return $row;
    }
}
