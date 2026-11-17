<?php

declare(strict_types=1);

namespace Modules\User\App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Modules\User\App\Contracts\CustomerIdentityAuditServiceInterface;

final class AuditCustomerIdentityCommand extends Command
{
    protected $signature = 'users:audit-central-identity {--json : Emit an aggregate-only JSON report}';

    protected $description = 'Read-only central customer migration preflight; never merges accounts or enables global login.';

    public function handle(CustomerIdentityAuditServiceInterface $audit): int
    {
        try {
            $report = $audit->audit();
        } catch (QueryException) {
            // Never print SQL, connection credentials or identity bindings.
            $failure = [
                'schema_version' => 1,
                'read_only' => true,
                'audit_completed' => false,
                'identity_data_ready' => false,
                'authorization_cutover_ready' => false,
                'error_code' => 'identity_audit_database_error',
            ];
            if ($this->option('json')) {
                $this->line(json_encode($failure, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
            } else {
                $this->components->error('Identity audit could not read the database. Check the connection and schema; no readiness conclusion was produced.');
            }

            return 2;
        }
        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        } else {
            $this->table(['Check', 'Count'], collect($report['summary'])->map(fn ($value, $key) => [$key, $value])->values()->all());
            $this->components->warn('This data-only audit does not assess runtime authorization. Use endpoint regression evidence for the verification checklist.');
            foreach ($report['cutover_requirements'] as $requirement) {
                $this->line('- '.$requirement);
            }
        }

        return $report['identity_data_ready'] ? self::SUCCESS : self::FAILURE;
    }
}
