<?php

declare(strict_types=1);

namespace Modules\Review\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Review\App\Models\ProductAnswer;

class ProductAnswerRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return ProductAnswer::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    public function create(array $data): ProductAnswer
    {
        return parent::createOne($data);
    }
}
