<?php

namespace Modules\Core\App\Repositories;

use App\Repositories\CustomBaseRepository;
use Modules\Core\App\Models\Tag;

class TagRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return Tag::class;
    }
}
