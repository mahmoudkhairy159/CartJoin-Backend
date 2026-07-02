<?php

namespace Modules\Core\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Core\App\Models\Color;

class ColorRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return Color::class;
    }

    protected function fileFields(): array
    {
        return [];
    }
}
