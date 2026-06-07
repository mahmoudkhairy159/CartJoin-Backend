<?php

namespace Modules\Vehicle\App\Services;

use App\Support\AdminDropdown;
use App\Traits\HandlesImageAttachmentsTrait;
use App\Traits\UploadFileTrait;
use Illuminate\Support\Facades\DB;
use Modules\Vehicle\App\Contracts\VehicleModelServiceInterface;
use Modules\Vehicle\App\Models\VehicleModel;
use Modules\Vehicle\App\Repositories\VehicleModelRepository;

class VehicleModelService implements VehicleModelServiceInterface
{
    use HandlesImageAttachmentsTrait, UploadFileTrait;

    protected $vehicleModelRepository;

    protected $model;

    public function __construct(VehicleModelRepository $vehicleModelRepository)
    {
        $this->vehicleModelRepository = $vehicleModelRepository;
        $this->model = new VehicleModel;
    }

    public function list(array $filters, array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', array $withCount = [])
    {
        return $this->vehicleModelRepository->getAll(
            $filters,
            $with,
            $selected,
            $sortBy,
            $sortDirection,
            $withCount
        );
    }

    public function listForDropdown(
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = [],
        ?int $perPage = null
    ) {
        $query = $this->model->filter($filters);

        if (! empty($with)) {
            $query->with($with);
        }

        if (! empty($selected)) {
            $query->select($selected);
        }

        if (! empty($withCount)) {
            $query->withCount($withCount);
        }

        if (! empty($sortBy)) {
            $query->orderBy($sortBy, $sortDirection);
        } else {
            $query->orderBy('order', 'asc');
        }

        return AdminDropdown::resolve($query, $perPage);
    }

    public function create(array $data)
    {
        $vehicleModel = $this->vehicleModelRepository->createOne($data);

        if (isset($data['base_image'])) {
            $this->handleUploadBaseImage($vehicleModel, $data['base_image'], false);
        }

        if (isset($data['images']) && is_array($data['images'])) {
            if ($this->isPresignedImagesPayload($data['images'])) {
                $this->handlePresignedImages($vehicleModel, $data['images'], $data['created_by']);
            } elseif (request()->hasFile('images')) {
                $this->handleUploadImages($vehicleModel, $data['images'], $data['created_by']);
            }
        }

        return $vehicleModel;
    }

    public function find(string $id, array $with = [])
    {
        return $this->vehicleModelRepository->with($with)->find($id);
    }

    public function update(int $id, array $data)
    {

        try {
            DB::beginTransaction();
            $vehicleModel = $this->model->findOrFail($id);

            $vehicleModel->update($data);

            if (isset($data['base_image'])) {
                $this->handleUploadBaseImage($vehicleModel, $data['base_image'], true);
            }

            if (isset($data['images']) && is_array($data['images'])) {
                if ($this->isPresignedImagesPayload($data['images'])) {
                    $this->handlePresignedImages($vehicleModel, $data['images'], $data['updated_by']);
                } elseif (request()->hasFile('images')) {
                    $this->handleUploadImages($vehicleModel, $data['images'], created_by: $data['updated_by']);
                }
            }

            if (request()->has('deleted_images')) {
                $this->handleDeletedImages($vehicleModel, request()->input('deleted_images'));
            }

            DB::commit();

            return $vehicleModel;
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    public function delete(int $id)
    {
        return $this->vehicleModelRepository->deleteOne($id);
    }

    public function reorder(array $models): bool
    {
        foreach ($models as $model) {
            $this->vehicleModelRepository->updateOne(['order' => $model['order'], 'status' => $model['status']], $model['id']);
        }

        return true;
    }

    /**
     * Handle upload images
     *
     * @param  int  $created_by
     * @return void
     */
    private function handleUploadImages(VehicleModel $vehicleModel, array $images, $created_by)
    {
        foreach ($images as $image) {
            $vehicleModel->images()->create([
                'image' => $this->uploadFile($image, VehicleModel::FILES_DIRECTORY),
                'created_by' => $created_by,
            ]);
        }
    }

    /**
     * Handle upload base image
     *
     * @param  string  $image
     */
    private function handleUploadBaseImage(VehicleModel $vehicleModel, mixed $image, bool $deleteOldOne = false): void
    {
        if ($deleteOldOne && $vehicleModel->base_image) {
            $this->deleteFile($vehicleModel->base_image);
        }

        $vehicleModel->base_image = $this->resolveUploadedOrPresignedFile(
            $image,
            VehicleModel::FILES_DIRECTORY,
            $vehicleModel
        );
        $vehicleModel->save();
    }

    /**
     * @param  array<int, mixed>  $images
     */
    private function handlePresignedImages(VehicleModel $vehicleModel, array $images, int|string $createdBy): void
    {
        foreach ($images as $imageItem) {
            $key = is_string($imageItem) ? $imageItem : ($imageItem['key'] ?? null);

            if (! is_string($key)) {
                continue;
            }

            $vehicleModel->images()->create([
                'image' => $this->moveTempFileToModel($key, $vehicleModel),
                'created_by' => $createdBy,
            ]);
        }
    }

    /**
     * Handle deleted images
     *
     * @return void
     */
    private function handleDeletedImages(VehicleModel $vehicleModel, array $deletedImages)
    {
        $images = $vehicleModel->images()->whereIn('id', $deletedImages)->get();
        foreach ($images as $image) {
            $this->deleteFile($image->image);
            $image->delete();
        }
    }

    public function getByBrandId(string $vehicle_brand_id, array $with = [])
    {
        return $this->vehicleModelRepository
            ->with($with)
            ->filter(['brand' => $vehicle_brand_id])
            ->orderBy('order', 'asc')
            // ->paginate(config('app.pagination.per_page'));
            ->get();
    }
}
