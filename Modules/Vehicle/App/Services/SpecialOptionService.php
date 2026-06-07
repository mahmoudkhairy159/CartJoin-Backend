<?php

namespace Modules\Vehicle\App\Services;

use App\Support\AdminDropdown;
use App\Traits\UploadFileTrait;
use Modules\Vehicle\App\Contracts\SpecialOptionServiceInterface;
use Modules\Vehicle\App\Models\SpecialOption;
use Modules\Vehicle\App\Repositories\SpecialOptionRepository;

class SpecialOptionService implements SpecialOptionServiceInterface
{
    use UploadFileTrait;

    protected $specialOptionRepository;

    protected $model;

    public function __construct(SpecialOptionRepository $specialOptionRepository)
    {
        $this->specialOptionRepository = $specialOptionRepository;
        $this->model = new SpecialOption;
    }

    public function list(array $filters, array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', array $withCount = [])
    {
        return $this->specialOptionRepository->getAll(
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
        if (request()->hasFile('image')) {
            $data['image'] = $this->uploadFile(request()->file('image'), SpecialOption::FILES_DIRECTORY);
        }

        return $this->specialOptionRepository->createOne($data);
    }

    public function find(string $id, array $with = [])
    {
        return $this->specialOptionRepository->with($with)->find($id);
    }

    public function update(int $id, array $data)
    {
        if (request()->hasFile('image')) {
            if ($this->model->image) {
                $this->deleteFile($this->model->image);
            }
            $data['image'] = $this->uploadFile(request()->file('image'), SpecialOption::FILES_DIRECTORY);
        }

        return $this->specialOptionRepository->updateOne($data, $id);
    }

    public function delete(int $id)
    {
        return $this->specialOptionRepository->deleteOne($id);
    }

    public function reorder(array $options): bool
    {
        foreach ($options as $option) {
            $this->specialOptionRepository->updateOne(['order' => $option['order']], $option['id']);
        }

        return true;
    }
}
