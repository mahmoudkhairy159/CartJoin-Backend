<?php

namespace Modules\Core\App\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Modules\Core\App\Contracts\ColorInterface;
use Modules\Core\App\Models\Color;
use Modules\Core\App\Repositories\ColorRepository;

class ColorService implements ColorInterface
{
    public function __construct(protected ColorRepository $colorRepository) {}

    /**
     * List colors with filters
     *
     * @return Collection
     */
    public function index(array $filters, array $with = [])
    {
        return $this->colorRepository
            ->with($with)
            ->filter($filters)
            ->get();
    }

    /**
     * Store new color
     */
    public function store(array $data): Color
    {
        return $this->colorRepository->createOne($data);
    }

    /**
     * Update color
     *
     * @return void
     */
    public function update(int $id, array $data)
    {
        $color = $this->colorRepository->find($id);
        if (! $color) {
            throw new ModelNotFoundException;
        }

        return $this->colorRepository->update($data, $id);
    }

    /**
     * Delete color
     *
     * @return void
     */
    public function delete(int $id)
    {
        $color = $this->colorRepository->find($id);
        if (! $color) {
            throw new ModelNotFoundException;
        }

        return $this->colorRepository->delete($id);
    }
}
