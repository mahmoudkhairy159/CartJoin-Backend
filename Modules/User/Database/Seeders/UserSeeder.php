<?php

declare(strict_types=1);

namespace Modules\User\Database\Seeders;

use App\Support\PhoneNormalizer;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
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

        $predefinedUsers = $this->legacyUsers();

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
                [
                    'tenant_id' => $tenantId,
                    'email' => $userData['email'],
                ],
                array_merge($userData, [
                    'phone' => $normalizedPhone ?? $userData['phone'],
                    'normalized_phone' => $normalizedPhone,
                    'password' => 'Mky@123456',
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
                'name' => 'Mahmoud Khairy',
                'username' => 'mahmoudkhairy159',
                'email' => 'mahmoudkhairy159@gmail.com',
                'phone' => '+201117507344',
                'tenant_code' => 'TEN001',
            ],
            [
                'name' => 'Amina Hassan',
                'username' => 'amina.hassan',
                'email' => 'amina.hassan@northstar-seed.test',
                'phone' => '+201010011001',
                'tenant_code' => 'TEN001',
            ],
            [
                'name' => 'Omar Salah',
                'username' => 'omar.salah',
                'email' => 'omar.salah@northstar-seed.test',
                'phone' => '+201010011002',
                'tenant_code' => 'TEN001',
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
}
