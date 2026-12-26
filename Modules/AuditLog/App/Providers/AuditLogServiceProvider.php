<?php

declare(strict_types=1);

namespace Modules\AuditLog\App\Providers;

use App\Jobs\Tenancy\FanOutTenantsJob;
use Illuminate\Console\Scheduling\Schedule;
use Modules\AuditLog\App\Contracts\AuditLogRepositoryInterface;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\AuditLog\App\Jobs\PurgeAuditLogsJob;
use Modules\AuditLog\App\Models\AuditLog;
use Modules\AuditLog\App\Repositories\AuditLogRepository;
use Modules\AuditLog\App\Services\AuditLogService;
use Modules\AuditLog\App\Support\QueuedActivityLogger;
use Nwidart\Modules\Support\ModuleServiceProvider;
use Spatie\Activitylog\ActivityLogger;

final class AuditLogServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'AuditLog';

    protected string $nameLower = 'auditlog';

    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    public function register(): void
    {
        parent::register();

        $this->app->bind(AuditLogRepositoryInterface::class, AuditLogRepository::class);
        $this->app->bind(AuditLogServiceInterface::class, AuditLogService::class);
        $this->app->bind(ActivityLogger::class, QueuedActivityLogger::class);
    }

    public function boot(): void
    {
        parent::boot();

        config([
            'activitylog.activity_model' => AuditLog::class,
            'activitylog.table_name' => 'audit_logs',
            'activitylog.queue' => config('auditlog.queue', []),
        ]);

        $this->loadMigrationsFrom(module_path($this->name, 'Database/migrations'));
    }

    protected function registerConfig(): void
    {
        parent::registerConfig();
        $this->mergeConfigFrom(module_path($this->name, 'config/acl.php'), 'acl');
        $this->mergeConfigFrom(module_path($this->name, 'config/tenant_acl.php'), 'tenant-acl');
    }

    protected function configureSchedules(Schedule $schedule): void
    {
        $schedule->job(
            new FanOutTenantsJob(PurgeAuditLogsJob::class, childQueue: (string) config('auditlog.queue.name', 'maintenance')),
            'maintenance',
        )
            ->monthlyOn(1, '02:00')
            ->onOneServer()
            ->withoutOverlapping();

        $schedule->job(new PurgeAuditLogsJob(null), 'maintenance')
            ->name('purge-central-audit-logs')
            ->monthlyOn(1, '02:15')
            ->onOneServer()
            ->withoutOverlapping();
    }
}
