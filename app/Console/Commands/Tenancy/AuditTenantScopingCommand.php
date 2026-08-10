<?php

declare(strict_types=1);

namespace App\Console\Commands\Tenancy;

use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

final class AuditTenantScopingCommand extends Command
{
    protected $signature = 'tenancy:audit-scoping {--json : Emit machine-readable JSON}';

    protected $description = 'Read-only inventory of tenant-owned model scoping';

    public function handle(): int
    {
        $rows = $this->inventory();

        if ($this->option('json')) {
            $this->line((string) json_encode($rows->values()->all(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        $this->table(
            ['Model', 'Table', 'tenant_id', 'nullable', 'scope trait', 'repository predicate'],
            $rows->map(fn (array $row): array => array_values($row))->all(),
        );

        return self::SUCCESS;
    }

    /** @return Collection<int, array<string, string>> */
    private function inventory(): Collection
    {
        $root = base_path('Modules');

        return collect(File::glob($root.'/*/App/Models/*.php'))
            ->sort()
            ->map(function (string $modelPath) use ($root): array {
                $source = File::get($modelPath);
                $table = $this->tableName($source, $modelPath);
                $module = str_replace('\\', '/', explode('/App/Models/', str_replace('\\', '/', $modelPath))[0]);
                $migrationSegments = collect(File::glob($module.'/Database/migrations/*.php'))
                    ->sort()
                    ->flatMap(fn (string $path): array => $this->tableMigrationSegments(File::get($path), $table))
                    ->values();
                $migrationSource = $migrationSegments->implode("\n");
                $modelName = pathinfo($modelPath, PATHINFO_FILENAME);
                $repositorySource = collect(File::glob($module.'/App/Repositories/'.$modelName.'Repository.php'))
                    ->map(fn (string $path): string => File::get($path))
                    ->implode("\n");
                $hasTenantColumn = $table !== ''
                    && preg_match("/(?:foreignId|unsignedBigInteger)\\(['\"]tenant_id['\"]\\)/", $migrationSource) === 1;
                $nullable = false;
                foreach ($migrationSegments as $segment) {
                    if (preg_match("/(?:foreignId|unsignedBigInteger)\\(['\"]tenant_id['\"]\\)[^;]*nullable\\(false\\)/s", $segment) === 1) {
                        $nullable = false;
                    } elseif (preg_match("/(?:foreignId|unsignedBigInteger)\\(['\"]tenant_id['\"]\\)[^;]*nullable\\(\\)/s", $segment) === 1) {
                        $nullable = true;
                    }
                }

                return [
                    'model' => str_replace(
                        [rtrim(str_replace('\\', '/', $root), '/').'/', '.php'],
                        ['', ''],
                        str_replace('\\', '/', $modelPath),
                    ),
                    'table' => $table,
                    'tenant_id' => $hasTenantColumn ? 'yes' : 'no',
                    'nullable' => $nullable ? 'yes' : 'no',
                    'scope_trait' => str_contains($source, 'BelongsToCurrentTenant') ? 'yes' : 'no',
                    'repository_predicate' => str_contains($repositorySource, "where('tenant_id'")
                        || str_contains($repositorySource, 'where("tenant_id"') ? 'yes' : 'no',
                ];
            })
            ->values();
    }

    private function tableName(string $source, string $modelPath): string
    {
        if (preg_match('/protected \\$table\\s*=\\s*[\'\"]([^\'\"]+)[\'\"]/', $source, $matches) === 1) {
            return $matches[1];
        }

        return Str::snake(Str::pluralStudly(pathinfo($modelPath, PATHINFO_FILENAME)));
    }

    /** @return list<string> */
    private function tableMigrationSegments(string $source, string $table): array
    {
        if ($table === '') {
            return [];
        }

        $source = explode('public function down', $source, 2)[0];
        $segments = preg_split('/(?=Schema::(?:create|table)\s*\()/m', $source) ?: [];
        $pattern = '/^Schema::(?:create|table)\s*\(\s*[\'\"]'.preg_quote($table, '/').'[\'\"]/';

        return array_values(array_filter(
            $segments,
            static fn (string $segment): bool => preg_match($pattern, ltrim($segment)) === 1,
        ));
    }
}
