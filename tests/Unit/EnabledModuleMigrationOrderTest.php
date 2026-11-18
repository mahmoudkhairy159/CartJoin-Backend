<?php

declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

final class EnabledModuleMigrationOrderTest extends TestCase
{
    public function test_every_enabled_module_with_migrations_is_in_the_order_once(): void
    {
        $order = config('modules.paths.module_order');
        $enabled = json_decode(file_get_contents(base_path('modules_statuses.json')), true, flags: JSON_THROW_ON_ERROR);

        foreach ($enabled as $name => $active) {
            if (! $active) {
                continue;
            }

            $files = glob(base_path('Modules/'.$name.'/Database/migrations/*.php')) ?: [];
            $files = array_merge($files, glob(base_path('Modules/'.$name.'/database/migrations/*.php')) ?: []);
            if ($files !== []) {
                self::assertSame(1, count(array_keys($order, $name, true)), $name.' migrations are absent or duplicated in the ordered development installer.');
            }
        }
    }
}
