<?php

namespace Modules\User\Database\Seeders;

use App\Support\PhoneNormalizer;
use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Modules\Tenant\App\Enums\ContractTypeEnum;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantContract;
use Modules\User\App\Models\User;

class UserSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $contractsByTenantId = TenantContract::query()
            ->orderBy('id')
            ->get()
            ->groupBy('tenant_id');

        if ($contractsByTenantId->isEmpty()) {
            $this->command->warn('No tenant contracts found. Please run TenantContractSeeder first.');
            $this->seedStatistics('UserSeeder', [
                'Status' => 'skipped — no tenant contracts',
            ]);

            return;
        }

        $tenantIdsByCode = Tenant::query()->pluck('id', 'code')->all();

        $predefinedUsers = [
            // TEN006 — Mentmena (@mentmena.com)
            [
                'name' => 'Mahmoud Khairy',
                'username' => 'mahmoud.khairy',
                'email' => 'mahmoud.khairy@mentmena.com',
                'phone' => '01117507344',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'verified_at' => now(),
                'tenant_code' => 'TEN006',
                'type' => 1,
            ],
            [
                'name' => 'Yousef Khalil',
                'username' => 'y.khalil',
                'email' => 'y.khalil@mentmena.com',
                'phone' => '01117507354',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'verified_at' => now(),
                'tenant_code' => 'TEN006',
                'type' => 1,
                'tenant_contract_type' => ContractTypeEnum::FIXED_DESTINATION->value,
            ],
            [
                'name' => 'Ahmed Nouby',
                'username' => 'ahmed.nouby',
                'email' => 'ahmed.nouby@mentmena.com',
                'phone' => '01012345678',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'verified_at' => now(),
                'tenant_code' => 'TEN006',
                'type' => 1,
            ],
            [
                'name' => 'Ahmed Eissa',
                'username' => 'ahmed.eissa.user',
                'email' => 'ahmed.eissa@mentmena.com',
                'phone' => '01025323205',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'verified_at' => now(),
                'tenant_code' => 'TEN006',
                'type' => 1,
                'tenant_contract_type' => ContractTypeEnum::FIXED_DESTINATION->value,
            ],
            [
                'name' => 'Ahmed Adel',
                'username' => 'ahmed.adel.user',
                'email' => 'ahmed.adel@mentmena.com',
                'phone' => '01023456789',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'verified_at' => now(),
                'tenant_code' => 'TEN006',
                'type' => 1,
            ],
            [
                'name' => 'Assem Ammar',
                'username' => 'assem.ammar.user',
                'email' => 'assem.ammar@mentmena.com',
                'phone' => '01067890123',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'verified_at' => now(),
                'tenant_code' => 'TEN006',
                'type' => 1,
            ],
            // Staging — Rider app (same credentials as stg environment docs)
            [
                'name' => 'Test Rider',
                'username' => 'test.rider',
                'email' => 'test.rider@mentmena.com',
                'phone' => '01099900001',
                'password' => 'Alouf@12345',
                'status' => 1,
                'blocked' => 0,
                'verified_at' => now(),
                'tenant_code' => 'TEN006',
                'type' => 1,
            ],

            // TEN001 — PepsiCo Egypt (@pepsico-seed.eg)
            [
                'name' => 'Omar El-Shinnawi',
                'username' => 'omar.shinnawi',
                'email' => 'omar.shinnawi@pepsico-seed.eg',
                'phone' => '01010011001',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'verified_at' => now(),
                'tenant_code' => 'TEN001',
                'type' => 1,
            ],
            [
                'name' => 'Nadine Fahmy',
                'username' => 'nadine.fahmy',
                'email' => 'nadine.fahmy@pepsico-seed.eg',
                'phone' => '01010011002',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'verified_at' => now(),
                'tenant_code' => 'TEN001',
                'type' => 1,
                'tenant_contract_type' => ContractTypeEnum::FIXED_DESTINATION->value,
            ],
            [
                'name' => 'Karim Wael',
                'username' => 'karim.wael',
                'email' => 'karim.wael@pepsico-seed.eg',
                'phone' => '01010011003',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'verified_at' => now(),
                'tenant_code' => 'TEN001',
                'type' => 1,
            ],

            // TEN002 — Chipsy Egypt (@chipsy-seed.eg)
            [
                'name' => 'Salah Mohsen',
                'username' => 'salah.mohsen',
                'email' => 'salah.mohsen@chipsy-seed.eg',
                'phone' => '01020022001',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'verified_at' => now(),
                'tenant_code' => 'TEN002',
                'type' => 1,
            ],
            [
                'name' => 'Abdullah Ali',
                'username' => 'abdullah.ali',
                'email' => 'abdullah.ali@chipsy-seed.eg',
                'phone' => '01020022002',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'verified_at' => now(),
                'tenant_code' => 'TEN002',
                'type' => 2,
                'tenant_contract_type' => ContractTypeEnum::FIXED_DESTINATION->value,
            ],
            [
                'name' => 'Ali Younis',
                'username' => 'ali.younis',
                'email' => 'ali.younis@chipsy-seed.eg',
                'phone' => '01020022003',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'verified_at' => now(),
                'tenant_code' => 'TEN002',
                'type' => 2,
                'tenant_contract_type' => ContractTypeEnum::FIXED_DESTINATION->value,
            ],
            [
                'name' => 'Walid Nasser',
                'username' => 'walid.nasser',
                'email' => 'walid.nasser@chipsy-seed.eg',
                'phone' => '01020022004',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'verified_at' => now(),
                'tenant_code' => 'TEN002',
                'type' => 1,
            ],

            // TEN003 — Unilever Egypt (@unilever-seed.eg)
            [
                'name' => 'Layla Rashad',
                'username' => 'layla.rashad',
                'email' => 'layla.rashad@unilever-seed.eg',
                'phone' => '01030033001',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'verified_at' => now(),
                'tenant_code' => 'TEN003',
                'type' => 1,
            ],
            [
                'name' => 'Yasser Hamza',
                'username' => 'yasser.hamza',
                'email' => 'yasser.hamza@unilever-seed.eg',
                'phone' => '01030033002',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'verified_at' => now(),
                'tenant_code' => 'TEN003',
                'type' => 1,
                'tenant_contract_type' => ContractTypeEnum::FIXED_DESTINATION->value,
            ],
            [
                'name' => 'Samih Kamel',
                'username' => 'samih.kamel',
                'email' => 'samih.kamel@unilever-seed.eg',
                'phone' => '01030033003',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'verified_at' => now(),
                'tenant_code' => 'TEN003',
                'type' => 1,
            ],

            // TEN004 — Juhayna (@juhayna-seed.eg)
            [
                'name' => 'Hisham Adel',
                'username' => 'hisham.adel',
                'email' => 'hisham.adel@juhayna-seed.eg',
                'phone' => '01040044001',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'verified_at' => now(),
                'tenant_code' => 'TEN004',
                'type' => 1,
            ],
            [
                'name' => 'Mona Rafaat',
                'username' => 'mona.rafaat',
                'email' => 'mona.rafaat@juhayna-seed.eg',
                'phone' => '01040044002',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'verified_at' => now(),
                'tenant_code' => 'TEN004',
                'type' => 1,
                'tenant_contract_type' => ContractTypeEnum::FIXED_DESTINATION->value,
            ],
            [
                'name' => 'Ibrahim Saad',
                'username' => 'ibrahim.saad',
                'email' => 'ibrahim.saad@juhayna-seed.eg',
                'phone' => '01040044003',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'verified_at' => now(),
                'tenant_code' => 'TEN004',
                'type' => 1,
            ],

            // TEN005 — Domty (@domty-seed.eg)
            [
                'name' => 'Rania Magdy',
                'username' => 'rania.magdy',
                'email' => 'rania.magdy@domty-seed.eg',
                'phone' => '01050055001',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'verified_at' => now(),
                'tenant_code' => 'TEN005',
                'type' => 1,
            ],
            [
                'name' => 'Tamer Rashwan',
                'username' => 'tamer.rashwan',
                'email' => 'tamer.rashwan@domty-seed.eg',
                'phone' => '01050055002',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'verified_at' => now(),
                'tenant_code' => 'TEN005',
                'type' => 1,
                'tenant_contract_type' => ContractTypeEnum::FIXED_DESTINATION->value,
            ],
            [
                'name' => 'Ghada Ali',
                'username' => 'ghada.ali',
                'email' => 'ghada.ali@domty-seed.eg',
                'phone' => '01050055003',
                'password' => '12345678',
                'status' => 1,
                'blocked' => 0,
                'verified_at' => now(),
                'tenant_code' => 'TEN005',
                'type' => 1,
            ],
        ];

        $createdCount = 0;
        $skippedCount = 0;

        // Create all predefined users with tenant_contract_id
        foreach ($predefinedUsers as $userData) {
            $tenantCode = $userData['tenant_code'] ?? null;
            unset($userData['tenant_code']);

            $desiredContractType = (int) ($userData['tenant_contract_type'] ?? ContractTypeEnum::FIXED_ROUTE->value);
            unset($userData['tenant_contract_type']);

            $tenantId = $tenantCode && isset($tenantIdsByCode[$tenantCode])
                ? (int) $tenantIdsByCode[$tenantCode]
                : null;

            if ($tenantId === null) {
                $this->command->warn("Unknown or missing tenant code for user {$userData['name']}. Skipping.");
                $skippedCount++;

                continue;
            }

            $userData['tenant_id'] = $tenantId;

            $contractsForTenant = $contractsByTenantId->get($tenantId, collect());

            if ($contractsForTenant->isEmpty()) {
                $this->command->warn("No contracts found for tenant_id {$tenantId}. Skipping user {$userData['name']}.");
                $skippedCount++;

                continue;
            }

            $contract = $contractsForTenant->first(
                fn(TenantContract $c): bool => $c->contract_type->value === $desiredContractType
            );

            if (! $contract) {
                $this->command->warn("No contract of type {$desiredContractType} for tenant_id {$tenantId}. Skipping user {$userData['name']}.");
                $skippedCount++;

                continue;
            }

            $userData['tenant_contract_id'] = $contract->id;
            User::create($userData);
            $createdCount++;
        }

        $this->command->info('Enhanced User seeder completed successfully!');

        // Summary by status for users that were actually created (definition subset)
        $statusSummary = [
            'Active & Approved' => 0,
            'Active & Pending' => 0,
            'Blocked' => 0,
            'Inactive' => 0,
        ];

        foreach ($predefinedUsers as $userData) {
            $tenantCode = $userData['tenant_code'] ?? null;
            $tid = $tenantCode && isset($tenantIdsByCode[$tenantCode]) ? (int) $tenantIdsByCode[$tenantCode] : null;
            $desiredContractType = (int) ($userData['tenant_contract_type'] ?? ContractTypeEnum::FIXED_ROUTE->value);
            if ($tid === null) {
                continue;
            }
            $contractsForTenant = $contractsByTenantId->get($tid, collect());
            $hasContract = $contractsForTenant->contains(
                fn(TenantContract $c): bool => $c->contract_type->value === $desiredContractType
            );
            if (! $hasContract) {
                continue;
            }
            if ($userData['status'] == 0) {
                $statusSummary['Inactive']++;
            } elseif ($userData['blocked'] == 1) {
                $statusSummary['Blocked']++;
            } elseif ($userData['verified_at'] !== null) {
                $statusSummary['Active & Approved']++;
            } else {
                $statusSummary['Active & Pending']++;
            }
        }

        $this->command->info('Users by status (seed definitions eligible for create):');
        foreach ($statusSummary as $status => $count) {
            $this->command->info("  • {$status}: {$count} users");
        }

        // Normalize phone fields after seeding (handles legacy local formats like 010... / 05...).
        User::query()
            ->select(['id', 'phone', 'pending_phone', 'phone_verified_at'])
            ->orderBy('id')
            ->chunkById(500, function ($chunk): void {
                foreach ($chunk as $user) {
                    $normalizedPhone = PhoneNormalizer::normalizePhone($user->phone);
                    $normalizedPendingPhone = PhoneNormalizer::normalizePhone($user->pending_phone);

                    $payload = [];
                    if ($normalizedPhone !== null) {
                        $payload['phone'] = $normalizedPhone;
                        $payload['normalized_phone'] = $normalizedPhone;
                        if (! $user->phone_verified_at) {
                            $payload['phone_verified_at'] = now();
                        }
                    }
                    if ($normalizedPendingPhone !== null) {
                        $payload['pending_phone'] = $normalizedPendingPhone;
                    }

                    if ($payload !== []) {
                        User::query()->whereKey($user->id)->update($payload);
                    }
                }
            });

        $this->seedStatistics('UserSeeder', [
            'Definitions in seeder' => count($predefinedUsers),
            'Rows created this run' => $createdCount,
            'Skipped (missing tenant/contract)' => $skippedCount,
            'Rows in users table' => User::count(),
        ]);
    }
}
