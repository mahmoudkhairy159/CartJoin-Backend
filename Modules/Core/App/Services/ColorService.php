<?php

namespace Modules\Core\App\Services;

use Modules\Core\App\Contracts\ColorInterface;
use Modules\Core\App\Models\Color;
use Modules\Core\App\Repositories\ColorRepository;

class ColorService implements ColorInterface
{

    public function __construct(protected ColorRepository $colorRepository,) {}

    /**
     * List colors with filters
     *
     * @param array $filters
     * @param array $with
     * @return \Illuminate\Database\Eloquent\Collection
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
     *
     * @param array $data
     * @return Color
     */
    public function store(array $data): Color
    {
        return $this->colorRepository->createOne($data);
    }

    /**
     * Update color
     *
     * @param int $id
     * @param array $data
     * @return void
     */
    public function update(int $id, array $data)
    {
        $color = $this->colorRepository->find($id);
        if (! $color) {
            throw new \Illuminate\Database\Eloquent\ModelNotFoundException();
        }
        return $this->colorRepository->update($data, $id);
    }

    /**
     * Delete color
     *
     * @param int $id
     * @return void
     */
    public function delete(int $id)
    {
        $color = $this->colorRepository->find($id);
        if (! $color) {
            throw new \Illuminate\Database\Eloquent\ModelNotFoundException();
        }
        return $this->colorRepository->delete($id);
    }
}
