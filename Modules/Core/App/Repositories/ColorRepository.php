<?php

namespace Modules\Core\App\Repositories;

use Modules\Core\App\Models\Color;
use Prettus\Repository\Eloquent\BaseRepository;

class ColorRepository extends BaseRepository
{
    public function model()
    {
        return Color::class;
    }

    public function createOne(array $data)
    {
        return $this->model->create($data);
    }
}
