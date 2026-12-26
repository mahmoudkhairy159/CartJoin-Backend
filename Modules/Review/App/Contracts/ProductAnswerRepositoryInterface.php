<?php

declare(strict_types=1);

namespace Modules\Review\App\Contracts;

use Modules\Review\App\Models\ProductAnswer;

interface ProductAnswerRepositoryInterface
{
    public function create(array $data): ProductAnswer;
}
