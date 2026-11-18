<?php

declare(strict_types=1);

namespace Modules\Core\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Core\App\Models\Tag;

class TagRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return Tag::class;
    }

    protected function fileFields(): array
    {
        return [];
    }
}
