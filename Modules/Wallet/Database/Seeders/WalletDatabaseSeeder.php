<?php

declare(strict_types=1);

namespace Modules\Wallet\Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Wallet seeder (T045).
 *
 * Wallet ships no reference policy/status data beyond what the migrations
 * default. Monetary balances are NEVER seeded — accounts are created lazily
 * on first credit and seeded only by tests/fixtures.
 */
class WalletDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // $this->call([]);
    }
}
