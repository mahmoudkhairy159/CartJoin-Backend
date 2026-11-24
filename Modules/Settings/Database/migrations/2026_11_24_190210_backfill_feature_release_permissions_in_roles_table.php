<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PERMISSIONS = [
        'settings.feature-flags.show' => 'settings.feature-releases.show',
        'settings.feature-flags.manage' => 'settings.feature-releases.manage',
    ];

    public function up(): void
    {
        $this->updatePermissions(static function (array $current): array {
            foreach (self::PERMISSIONS as $legacy => $release) {
                if (in_array($legacy, $current, true) && ! in_array($release, $current, true)) {
                    $current[] = $release;
                }
            }

            return $current;
        });
    }

    public function down(): void
    {
        $this->updatePermissions(static fn (array $current): array => array_values(array_diff(
            $current, array_values(self::PERMISSIONS),
        )));
    }

    private function updatePermissions(callable $map): void
    {
        DB::table('roles')->whereNotNull('permissions')->orderBy('id')->chunkById(100, static function ($roles) use ($map): void {
            foreach ($roles as $role) {
                $current = json_decode($role->permissions, true, flags: JSON_THROW_ON_ERROR);
                if (! is_array($current)) {
                    continue;
                }
                $updated = $map($current);
                if ($current !== $updated) {
                    DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode($updated, JSON_THROW_ON_ERROR)]);
                }
            }
        });
    }
};
