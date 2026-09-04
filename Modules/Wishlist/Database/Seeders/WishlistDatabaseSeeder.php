<?php

declare(strict_types=1);

namespace Modules\Wishlist\Database\Seeders;

use Illuminate\Database\Seeder;

class WishlistDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(WishlistSeeder::class);
    }
}
