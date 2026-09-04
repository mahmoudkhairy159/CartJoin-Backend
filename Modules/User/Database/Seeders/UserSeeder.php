<?php

declare(strict_types=1);

namespace Modules\User\Database\Seeders;

use App\Support\PhoneNormalizer;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Data\EgyptEcommerceCorporates;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;

class UserSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $tenantIdsByCode = Tenant::query()->pluck('id', 'code')->all();

        $predefinedUsers = array_merge($this->legacyUsers(), $this->egyptEcommerceUsers());

        $createdCount = 0;
        $skippedCount = 0;

        foreach ($predefinedUsers as $userData) {
            $tenantCode = $userData['tenant_code'];
            unset($userData['tenant_code']);

            $tenantId = isset($tenantIdsByCode[$tenantCode]) ? (int) $tenantIdsByCode[$tenantCode] : null;

            if ($tenantId === null) {
                $this->command->warn("Unknown tenant code for user {$userData['name']}. Skipping.");
                $skippedCount++;

                continue;
            }

            $normalizedPhone = PhoneNormalizer::normalizePhone($userData['phone']);

            User::query()->firstOrCreate(
                ['email' => $userData['email']],
                array_merge($userData, [
                    'phone' => $normalizedPhone ?? $userData['phone'],
                    'normalized_phone' => $normalizedPhone,
                    'password' => '12345678',
                    'is_active' => 1,
                    'blocked' => 0,
                    'verified_at' => now(),
                    'phone_verified_at' => now(),
                    'tenant_id' => $tenantId,
                ])
            );

            $createdCount++;
        }

        $this->command->info('User seeder completed successfully.');

        $this->seedStatistics('UserSeeder', [
            'Definitions in seeder' => count($predefinedUsers),
            'Legacy users' => 6,
            'Egypt e-commerce customers' => 50,
            'Rows created/ensured this run' => $createdCount,
            'Rows skipped this run' => $skippedCount,
            'Rows in users table' => User::count(),
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function legacyUsers(): array
    {
        return [
            [
                'name' => 'Amina Carter',
                'username' => 'amina.carter',
                'email' => 'amina.carter@northstar-seed.test',
                'phone' => '01010011001',
                'tenant_code' => 'TEN001',
            ],
            [
                'name' => 'Omar Stone',
                'username' => 'omar.stone',
                'email' => 'omar.stone@northstar-seed.test',
                'phone' => '01010011002',
                'tenant_code' => 'TEN001',
            ],
            [
                'name' => 'Nadine Brooks',
                'username' => 'nadine.brooks',
                'email' => 'nadine.brooks@riverlane-seed.test',
                'phone' => '01020022001',
                'tenant_code' => 'TEN002',
            ],
            [
                'name' => 'Karim Reed',
                'username' => 'karim.reed',
                'email' => 'karim.reed@riverlane-seed.test',
                'phone' => '01020022002',
                'tenant_code' => 'TEN002',
            ],
            [
                'name' => 'Layla Wells',
                'username' => 'layla.wells',
                'email' => 'layla.wells@palmbasket-seed.test',
                'phone' => '01030033001',
                'tenant_code' => 'TEN003',
            ],
            [
                'name' => 'Youssef Lane',
                'username' => 'youssef.lane',
                'email' => 'youssef.lane@palmbasket-seed.test',
                'phone' => '01030033002',
                'tenant_code' => 'TEN003',
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function egyptEcommerceUsers(): array
    {
        $users = [];

        foreach (EgyptEcommerceCorporates::all() as $i => $corp) {
            $username = 'cust.'.Str::slug($corp['slug'], '.');

            $users[] = [
                'name' => $corp['customer_name'],
                'username' => $username,
                'email' => $username.'@'.$corp['domain'],
                'phone' => EgyptEcommerceCorporates::localPhone($i + 4, 41),
                'tenant_code' => $corp['code'],
            ];
        }

        return $users;
    }
}
