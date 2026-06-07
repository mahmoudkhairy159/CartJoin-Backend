<?php

namespace Modules\Core\App\Repositories;

use Modules\Core\App\Models\Tag;
use Prettus\Repository\Eloquent\BaseRepository;

class TagRepository extends BaseRepository
{
    public function model()
    {
        return Tag::class;
    }
}
