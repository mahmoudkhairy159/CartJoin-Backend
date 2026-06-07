<?php

namespace Modules\Driver\App\Repositories;

use App\Traits\UploadFileTrait;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Driver\App\Models\Driver;
use Prettus\Repository\Eloquent\BaseRepository;

class DriverRepository extends BaseRepository
{
    use UploadFileTrait;

    public function model()
    {
        return Driver::class;
    }

    public function updateDriverImage(int $id, $data)
    {
        $updatedItem = $this->model->findOrFail($id);
        if (request()->hasFile('image') && $data['image']) {
            if ($updatedItem->image) {
                $this->deleteFile($updatedItem->image);
            }

            $data['image'] = $this->uploadFile(request()->file('image'), Driver::FILES_DIRECTORY);
        }
        $updatedItem->update(['image' => $data['image']]);

        return $updatedItem;
    }

    public function updateDriverLanguage(int $id, $data)
    {
        $updatedItem = $this->model->findOrFail($id);

        $updatedItem->profile->update(['preferred_locale' => $data['language']]);

        return $updatedItem;
    }

    public function updateDriverTheme(int $id, $data)
    {
        $updatedItem = $this->model->findOrFail($id);

        $updatedItem->profile->update(['dark_mode' => $data['dark_mode'] ?? 0]);

        return $updatedItem;
    }

    public function deleteOne(int $id)
    {
        $model = $this->model->findOrFail($id);
        if ($model->image) {
            $this->deleteFile($model->image);
        }

        if ($model->license && $model->license->image) {
            $this->model->deleteFile($model->license->image);
        }

        return $model->delete();
    }

    public function setFcmToken(array $data)
    {
        try {
            DB::beginTransaction();
            $updated = request()->user()->fcmTokens()->updateOrCreate(
                ['token' => $data['token']],
                [
                    'device_id' => $data['device_id'],
                ]
            );
            DB::commit();

            return $updated;
        } catch (\Throwable $th) {
            DB::rollBack();

            return false;
        }
    }

    public function getDriverNotificationSettings($driver)
    {
        if (! $driver) {
            return null;
        }

        $notificationSetting = $driver->notificationSettings()->firstOrNew([]);

        // Save the new notification setting record if it's not already saved
        if (! $notificationSetting->exists) {
            $notificationSetting->save();
        }

        return $notificationSetting;
    }

    public function updateDriverNotificationSettings($driver, array $data)
    {
        if (! $driver) {
            return null;
        }

        $notificationSetting = $driver->notificationSettings()->firstOrNew([]);

        $notificationSetting->fill($data);
        $notificationSetting->save();

        return $notificationSetting;
    }

    public function updateDriverLastLoginAt($driver)
    {

        $driver->update([
            'last_login_at' => Carbon::now(),
        ]);
    }

    public function toggleDriverStatus(int $id)
    {
        $driver = $this->model->find($id);
        if (! $driver) {
            throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException('not-found');
        }
        $driver->status = $driver->status === 1 ? 0 : 1;

        $driver->save();

        return $driver;
    }

    public function verify($driverId)
    {
        DB::beginTransaction();
        try {

            $driver = $this->model->findOrFail($driverId);

            $status = 1;

            $driver->update([
                'email_verified_at' => Carbon::now(),
                'phone_verified_at' => Carbon::now(),
                'status' => $status,
            ]);

            $driver->otps()->delete();
            DB::commit();

            return true;
        } catch (\Throwable $th) {

            DB::rollBack();

            return false;
        }
    }

    public function updatePassword(Driver $driver, $password)
    {
        return $driver->update([
            'password' => $password,
            'must_change_password' => false,
        ]);
    }

    /**
     * Get drivers count for export estimation
     */
    public function getDriversCountForExport(array $filters = []): int
    {
        $query = $this->model->newQuery();

        // Apply filters if provided
        if (! empty($filters)) {
            $query = $this->filter($filters);
        }

        return $query->count();
    }

    /**
     * Get all drivers with filtering, relationships, and sorting
     *
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function getAll(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', array $withCount = [])
    {
        $query = $this->model->filter($filters);

        // Apply relationships
        if (! empty($with)) {
            $query->with($with);
        }

        // Apply withCount
        if (! empty($withCount)) {
            $query->withCount($withCount);
        }

        // Apply field selection
        if (! empty($selected)) {
            $query->select($selected);
        }

        // Apply sorting
        if ($sortBy) {
            $query->orderBy($sortBy, $sortDirection);
        } else {
            $query->orderBy('created_at', $sortDirection);
        }

        return $query;
    }

    /**
     * Get one driver by ID with relationships and field selection
     *
     * @return Driver|null
     */
    public function getOneById($id, array $with = [], array $selected = [], array $withCount = [])
    {
        $query = $this->model->where('id', $id);

        // Apply relationships
        if (! empty($with)) {
            $query->with($with);
        }

        // Apply withCount
        if (! empty($withCount)) {
            $query->withCount($withCount);
        }

        // Apply field selection
        if (! empty($selected)) {
            $query->select($selected);
        }

        return $query->first();
    }

    public function createOne(array $data)
    {
        try {
            DB::beginTransaction();

            if (request()->hasFile('image')) {
                $data['image'] = $this->uploadFile(request()->file('image'), Driver::FILES_DIRECTORY);
            }


            $created = $this->model->create($data);

            // create profile
            $this->createOrUpdateDriverProfile($created, $data);

            // create license
            $this->createOrUpdateDriverLicense($created, $data);

            DB::commit();

            return $created;
        } catch (\Throwable $th) {
            DB::rollBack();

            return false;
        }
    }

    /**
     * Create the driver profile
     *
     * @param  \Illuminate\Database\Eloquent\Model  $driver
     * @return mixed
     */
    private function createOrUpdateDriverProfile($driver, array $profileData)
    {
        $profileDataArr = [
            'driver_id' => $driver->id,
        ];

        // Only set & update keys if they're explicitly provided and not null
        $fields = [
            'bio',
            'address',
            'preferred_locale',
            'birthday', // will be mapped to 'date_of_birth'
            'nationality',
            'national_id',
            'home_area',
            'alternate_number',
            'emergency_contact',
            'additional_information',
            'preferences',
            'address_latitude',
            'address_longitude',
            'parking_address',
            'parking_latitude',
            'parking_longitude',
        ];

        foreach ($fields as $field) {
            if (array_key_exists($field, $profileData) && $profileData[$field] !== null) {
                if ($field === 'birthday') {
                    $profileDataArr['date_of_birth'] = $profileData['birthday'];
                } elseif ($field === 'preferred_locale') {
                    // If provided, use it, else fallback to default ar only if creating new
                    $profileDataArr['preferred_locale'] = $profileData['preferred_locale'] ?? 'ar';
                } else {
                    $profileDataArr[$field] = $profileData[$field];
                }
            }
        }

        // Ensure 'preferred_locale' gets filled if NOT provided at all (for creation, fallback to 'ar')
        if (! isset($profileDataArr['preferred_locale'])) {
            $profileDataArr['preferred_locale'] = 'ar';
        }

        return $driver->profile()->updateOrCreate(
            ['driver_id' => $driver->id],
            $profileDataArr
        );
    }

    /**
     * Create the driver license
     *
     * @param  \Illuminate\Database\Eloquent\Model  $driver
     * @return mixed
     */
    private function createOrUpdateDriverLicense($driver, array $licenseData)
    {
        $license = $driver->license()->first();

        $licenseImagePath = $license->image ?? null;

        if (! empty($licenseData['license_image']) && $licenseData['license_image'] instanceof \Illuminate\Http\UploadedFile) {
            if ($license && $license->image) {
                $this->deleteFile($license->image);
            }
            $licenseImagePath = $this->uploadFile($licenseData['license_image'], Driver::FILES_DIRECTORY);
        }

        $licenseDataArr = [
            'driver_id' => $driver->id,
            'image' => $licenseImagePath,
            'license_number' => $licenseData['license_number'] ?? $license?->license_number,
            'issue_date' => $licenseData['issue_date'] ?? $license?->issue_date, // already in Y-m-d format
            'expiry_date' => $licenseData['expiry_date'] ?? $license?->expiry_date,
            'plate_type' => $licenseData['plate_type'] ?? $license?->plate_type,
            'issuing_authority' => $licenseData['authority'] ?? $license?->issuing_authority,
            'license_class' => $licenseData['class'] ?? $license?->license_class,
            'restrictions' => $licenseData['restrictions'] ?? $license?->restrictions,
            'is_valid' => $licenseData['is_valid'] ?? $license?->is_valid ?? true,
            'notes' => $licenseData['notes'] ?? $license?->notes,
            'created_by' => $license?->created_by ?? auth()->guard('admin-api')->id(),
            'updated_by' => auth()->guard('admin-api')->id(),
        ];

        if ($license) {
            $license->update($licenseDataArr);

            return $license->refresh();
        }

        return $driver->license()->create($licenseDataArr);
    }

    public function updateOne(array $data, $id)
    {
        try {
            DB::beginTransaction();

            $driver = $this->model->findOrFail($id);

            if (! empty($data['image']) && $data['image'] instanceof \Illuminate\Http\UploadedFile) {
                if ($driver->image) {
                    $this->deleteFile($driver->image);
                }
                $data['image'] = $this->uploadFile($data['image'], Driver::FILES_DIRECTORY);
            }
            $driver->update($data);

            // Update related profile and license
            $this->createOrUpdateDriverProfile($driver, $data);
            $this->createOrUpdateDriverLicense($driver, $data);

            DB::commit();

            return $driver->fresh();
        } catch (\Throwable $th) {
            DB::rollBack();
            report($th);

            return false;
        }
    }

    /**
     * Find admin by identity (email or username)
     *
     * @return Admin|null
     */
    public function findByIdentity(string $identity): ?Driver
    {
        return $this->model->with(['profile', 'license', 'vehicle'])->where('email', $identity)
            ->orWhere('username', $identity)
            ->orWhere('phone', $identity)
            ->orWhere('normalized_phone', $identity)
            ->first();
    }

    public function findByPhone(string $phone): ?Driver
    {
        return $this->model->where('phone', $phone)
            ->orWhere('normalized_phone', $phone)
            ->first();
    }

    /**
     * Reset login attempts
     */
    public function resetLoginAttempts(int $driverId): bool
    {
        return $this->update([
            'login_attempts' => 0,
            'last_failed_login_at' => null,
        ], $driverId) !== false;
    }

    /**
     * Restore driver account (clear deleted_by_user_at).
     */
    public function restoreDriverAccount(int $id): Driver
    {
        $driver = $this->model->find($id);
        if (! $driver) {
            throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException('not-found');
        }

        $driver->update(['deleted_by_user_at' => null]);

        return $driver;
    }
}
